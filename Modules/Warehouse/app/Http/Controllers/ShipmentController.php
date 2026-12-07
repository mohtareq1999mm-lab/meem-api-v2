<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Order\Models\Shipment;
use Modules\Order\Services\Shipment\ShipmentManualCorrectionService;
use Modules\Order\Services\ShipmentService;
use Modules\Warehouse\Exceptions\WmsConflictException;
use Modules\Warehouse\Http\Requests\BatchCommandRequest;
use Modules\Warehouse\Http\Requests\BulkCreateShipmentsRequest;
use Modules\Warehouse\Http\Requests\BulkShipmentActionRequest;
use Modules\Warehouse\Http\Requests\CreateShipmentRequest;
use Modules\Warehouse\Http\Requests\ListShipmentsRequest;
use Modules\Warehouse\Http\Requests\ManualShipmentCorrectionRequest;
use Modules\Warehouse\Http\Requests\ShipmentNotesRequest;
use Modules\Warehouse\Http\Resources\ShipmentDetailResource;
use Modules\Warehouse\Http\Resources\ShipmentResource;
use Modules\Warehouse\Models\Fulfillment;
use Modules\Warehouse\Services\WarehouseAccess;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * P9-8: fulfillment-scoped shipment HTTP adapter — parity port of legacy
 * App\Http\Controllers\Api\Admin\Wms\ShipmentController (360 lines).
 *
 * Scope resolves via shipment.fulfillment_id -> fulfillment.warehouse_id; order-only labels (null
 * fulfillment_id) are NOT part of the WMS surface and 404 here (they stay on the order shipment surface).
 * index() adds three resolution branches: fulfillment-scoped, home-warehouse-scoped, and global for
 * view-all-shipments / manage-warehouse holders (the boundary service decides, via WarehouseAccess).
 *
 * State ownership: ShipmentService owns shipment rows, FulfillmentTransition owns the
 * ready_to_ship -> shipped -> delivered fulfillment moves (inside the service), Order Flow owns orders
 * (maybeCompleteOrder is service-internal and guarded; this adapter never writes orders.status).
 *
 * The legacy controller-constructor permission middleware is registered per route instead (same effective
 * gate), the B8g/B9c8b convention in this module.
 */
class ShipmentController extends WmsAdminController
{
    public function __construct(
        private readonly ShipmentService $shipments,
        private readonly ShipmentManualCorrectionService $manualCorrections,
    ) {}

    private function shipmentWarehouseId(Shipment $shipment): int
    {
        // Fail-closed: a WMS-surfaced shipment always has a fulfillment.
        $fulfillment = Fulfillment::whereKey((int) $shipment->fulfillment_id)->firstOrFail();

        return (int) $fulfillment->warehouse_id;
    }

    /**
     * GET /api/v1/admin/shipments
     */
    public function index(ListShipmentsRequest $request): JsonResponse
    {
        $fulfillmentId = $request->validated('fulfillment_id');

        if ($fulfillmentId !== null) {
            $fulfillment = Fulfillment::whereKey((int) $fulfillmentId)->firstOrFail();
            $this->authorizeWarehouseScope((int) $fulfillment->warehouse_id, 'view-shipment', true);

            $query = Shipment::query()->where('fulfillment_id', $fulfillment->id);
        } else {
            // Single source of truth for the roomy-read grants (boundary
            // service), fail-soft per permission (a missing permission row
            // must not demote a global reader).
            $canViewAll = app(WarehouseAccess::class)->isGlobalShipmentReader(auth()->user());

            $warehouseId = $request->validated('warehouse_id');

            if ($canViewAll && $warehouseId === null) {
                // Global view: see all WMS shipments across all warehouses
                $query = Shipment::query()->whereNotNull('fulfillment_id');
            } else {
                $targetWarehouseId = $warehouseId !== null
                    ? (int) $warehouseId
                    : app(WarehouseAccess::class)->warehouseIdFor(auth()->user());

                $this->authorizeWarehouseScope($targetWarehouseId, 'view-shipment', true);

                $query = Shipment::query()->whereHas('fulfillment', function ($q) use ($targetWarehouseId) {
                    if ($targetWarehouseId !== null) {
                        $q->where('warehouse_id', $targetWarehouseId);
                    }
                });
            }
        }

        $query->orderByDesc('id');

        $status = $request->validated('status');
        if ($status !== null) {
            $query->where('status', $status);
        }

        $perPage = min((int) ($request->validated('limit') ?? 15), 100);

        return $this->apiResponse(
            __('wms.shipment.fetched_many'),
            200,
            true,
            ShipmentResource::collection($query->paginate($perPage))
        );
    }

    /**
     * GET /api/v1/admin/shipments/{id}
     */
    public function show(int $id): JsonResponse
    {
        $shipment = Shipment::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($this->shipmentWarehouseId($shipment), 'view-shipment', true);

        return $this->apiResponse(
            __('wms.shipment.fetched_one'),
            200,
            true,
            ShipmentDetailResource::make($shipment)
        );
    }

    /**
     * POST /api/v1/admin/fulfillments/{id}/shipments
     *
     * #147: repeating creation for the same fulfillment returns the canonical
     * active shipment (200 replay, no duplicate active row). Keyed replay for
     * the same fulfillment returns the same row. The same key for a different
     * fulfillment is refused loudly (409). Unknown external booking state on
     * the canonical shipment is a reconciliation boundary and refuses retry.
     * Cancelled / non-ready fulfillments refuse with 422.
     */
    public function store(CreateShipmentRequest $request, int $id): JsonResponse
    {
        $fulfillment = Fulfillment::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope((int) $fulfillment->warehouse_id, 'create-shipment');

        $data = array_filter([
            'courier' => $request->validated('courier'),
            'shipping_method' => $request->validated('shipping_method'),
            'destination_address' => $request->validated('destination_address'),
            'notes' => $request->validated('notes'),
        ], fn ($v) => $v !== null);

        $key = $request->validated('idempotency_key');
        // Response-code hint only: the service remains the replay authority.
        // #147 makes same-fulfillment repeats idempotent (keyed and unkeyed).
        $replay = ($key !== null
            && Shipment::where('idempotency_key', $key)->where('fulfillment_id', $fulfillment->id)->exists())
            || Shipment::where('fulfillment_id', $fulfillment->id)
                ->whereNotIn('status', Shipment::TERMINAL_STATUSES)
                ->exists();

        try {
            $shipment = $this->shipments->createForFulfillment(
                $fulfillment,
                $data,
                $key
            );
        } catch (WmsConflictException $e) {
            // Key-reuse contention / reconciliation boundary -> 409 (typed).
            $this->conflict($e->getMessage());
        } catch (RuntimeException $e) {
            $this->unprocessable($e->getMessage());
        }

        $wasReplay = $replay || ! $shipment->wasRecentlyCreated;

        return $this->apiResponse(
            $wasReplay ? __('wms.shipment.replay_exists') : __('wms.shipment.created'),
            $wasReplay ? 200 : 201,
            true,
            ShipmentDetailResource::make($shipment->fresh())
        );
    }

    /**
     * POST /api/v1/admin/fulfillments/create-shipments
     */
    public function bulkCreateShipments(BulkCreateShipmentsRequest $request): JsonResponse
    {
        $data = $request->validated();
        $fulfillmentIds = $data['fulfillment_ids'];
        unset($data['fulfillment_ids']);

        $result = $this->shipments->bulkCreateForFulfillments($fulfillmentIds, $data);

        return $this->apiResponse(
            __('wms.shipment.created'),
            200,
            true,
            $result
        );
    }

    /**
     * POST /api/v1/admin/shipments/bulk-dispatch
     */
    public function bulkDispatch(BulkShipmentActionRequest $request): JsonResponse
    {
        $result = $this->shipments->bulkDispatch(
            $request->validated('shipment_ids'),
            $request->validated('notes')
        );

        return $this->apiResponse(
            __('wms.shipment.dispatched'),
            200,
            true,
            $result
        );
    }

    /**
     * POST /api/v1/admin/shipments/bulk-deliver
     */
    public function bulkDeliver(BulkShipmentActionRequest $request): JsonResponse
    {
        $result = $this->shipments->bulkDeliver(
            $request->validated('shipment_ids'),
            $request->validated('notes')
        );

        return $this->apiResponse(
            __('wms.shipment.delivered'),
            200,
            true,
            $result
        );
    }

    /**
     * POST /api/v1/admin/shipments/{id}/dispatch
     *
     * Carrier handoff: label_created -> picked_up, fulfillment
     * ready_to_ship -> shipped inside the service. Duplicate dispatch
     * refuses loudly (422) — never a silent no-op.
     */
    public function dispatchShipment(ShipmentNotesRequest $request, int $id): JsonResponse
    {
        $shipment = Shipment::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($this->shipmentWarehouseId($shipment), 'update-shipment');

        try {
            $dispatched = $this->shipments->dispatch((int) $shipment->id, $request->validated('notes'));
        } catch (RuntimeException $e) {
            $this->unprocessable($e->getMessage());
        }

        return $this->apiResponse(
            __('wms.shipment.dispatched'),
            200,
            true,
            ShipmentDetailResource::make($dispatched->fresh())
        );
    }

    /**
     * POST /api/v1/admin/shipments/{id}/deliver
     *
     * Staff-confirmed delivery walks picked_up -> in_transit -> out_for_delivery -> delivered and completes the
     * order when the locked rule holds (inside the service). Re-delivery is a safe 200 replay.
     */
    public function markDelivered(ShipmentNotesRequest $request, int $id): JsonResponse
    {
        $shipment = Shipment::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($this->shipmentWarehouseId($shipment), 'update-shipment');

        try {
            $delivered = $this->shipments->markDelivered((int) $shipment->id, $request->validated('notes'));
        } catch (RuntimeException $e) {
            $this->unprocessable($e->getMessage());
        }

        return $this->apiResponse(
            __('wms.shipment.delivered'),
            200,
            true,
            ShipmentDetailResource::make($delivered->fresh())
        );
    }

    /**
     * POST /api/v1/admin/shipments/{id}/cancel
     *
     * Canonical shipment cancellation. Terminal states refuse (422); a shipped/delivered fulfillment refuses —
     * cancellation never moves fulfillment backward. The row is retained with reason/source/actor.
     */
    public function cancelShipment(BatchCommandRequest $request, int $id): JsonResponse
    {
        $shipment = Shipment::whereKey($id)->firstOrFail();
        $this->authorizeWarehouseScope($this->shipmentWarehouseId($shipment), 'update-shipment');

        try {
            $cancelled = $this->shipments->cancelShipment(
                (int) $shipment->id,
                (string) $request->validated('reason'),
                ['cancel_source' => 'admin_api', 'cancelled_by' => $this->actorId()]
            );
        } catch (\InvalidArgumentException $e) {
            $this->unprocessable($e->getMessage());
        } catch (RuntimeException $e) {
            $this->unprocessable($e->getMessage());
        }

        return $this->apiResponse(
            __('wms.shipment.cancelled'),
            200,
            true,
            ShipmentDetailResource::make($cancelled->fresh())
        );
    }

    public function manualCorrection(ManualShipmentCorrectionRequest $request, int $id): JsonResponse
    {
        $shipment = Shipment::whereKey($id)->firstOrFail();
        if ($shipment->fulfillment_id === null) {
            throw new NotFoundHttpException('Resource Not Found');
        }
        $this->authorizeWarehouseScope($this->shipmentWarehouseId($shipment), 'update-shipment');

        try {
            $correction = $this->manualCorrections->correct(
                (int) $shipment->id,
                (string) $request->validated('status'),
                (string) $request->validated('reason'),
                $this->actorId(),
            );
        } catch (\InvalidArgumentException|RuntimeException $e) {
            $this->unprocessable($e->getMessage());
        }

        return $this->apiResponse(__('wms.shipment.updated'), 200, true, [
            'shipment' => ShipmentDetailResource::make($shipment->fresh()),
            'correction' => [
                'id' => $correction->id,
                'shipment_id' => $correction->shipment_id,
                'old_status' => $correction->old_status,
                'new_status' => $correction->new_status,
                'reason' => $correction->reason,
                'actor_id' => $correction->actor_id,
                'timeline_event_id' => $correction->timeline_event_id,
                'created_at' => $correction->created_at?->toIso8601String(),
            ],
        ]);
    }
}

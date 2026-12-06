<?php

declare(strict_types=1);

namespace Modules\Order\Http\Controllers;

use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Order\Http\Requests\Shipment\CreateShipmentRequest;
use Modules\Order\Http\Requests\Shipment\UpdateShipmentRequest;
use Modules\Order\Http\Requests\Shipment\UpdateShipmentStatusRequest;
use Modules\Order\Http\Resources\ShipmentResource;
use Modules\Order\Services\ShipmentService;

/**
 * #166: Legacy shipment compatibility shim — parity port of legacy
 * app/Http/Controllers/Api/ShipmentController.php (all routed methods).
 *
 * Response shapes are preserved for current consumers. All writes delegate to ShipmentService; this
 * controller must not mutate shipment status directly.
 *
 * B8g: the permission gates live on the routes (same effective gate as the legacy constructor middleware).
 * The legacy trackShipment() method has no live route (its route line is commented out at routes/api.php
 * 421) and is not ported.
 */
class ShipmentController extends CoreController
{
    use ApiResponse;

    public function __construct(
        private readonly ShipmentService $shipmentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        // Capped pagination (InvoiceController / UserController pattern) — previously an unbounded `limit`
        // could exhaust memory.
        $limit = min(max((int) $request->get('limit', 15), 1), 100);
        $shipments = $this->shipmentService->list(
            $request->only(['order_id', 'status', 'courier', 'tracking_number', 'from', 'to']),
            $limit,
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ShipmentResource::collection($shipments));
    }

    public function show(int $id): JsonResponse
    {
        $shipment = $this->shipmentService->find($id);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ShipmentResource::make($shipment));
    }

    public function showByUuid(string $uuid): JsonResponse
    {
        $shipment = $this->shipmentService->findByUuid($uuid);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ShipmentResource::make($shipment));
    }

    public function store(CreateShipmentRequest $request): JsonResponse
    {
        $shipment = $this->shipmentService->create($request->validated());

        return $this->apiResponse(SHIPMENT_CREATED_SUCCESSFULLY, 201, true, ShipmentResource::make($shipment));
    }

    public function updateStatus(UpdateShipmentStatusRequest $request, int $id): JsonResponse
    {
        try {
            $shipment = $this->shipmentService->updateStatus(
                $id,
                $request->validated('status'),
                $request->validated('notes'),
            );

            return $this->apiResponse(SHIPMENT_STATUS_UPDATED, 200, true, ShipmentResource::make($shipment));
        } catch (\RuntimeException $e) {
            return $this->apiResponse($e->getMessage(), 422, false);
        }
    }

    public function update(UpdateShipmentRequest $request, int $id): JsonResponse
    {
        $shipment = $this->shipmentService->update($id, $request->validated());

        return $this->apiResponse(SHIPMENT_UPDATED_SUCCESSFULLY, 200, true, ShipmentResource::make($shipment));
    }
}

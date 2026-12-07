<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Controllers;

use App\Enums\Permission;
use Illuminate\Http\JsonResponse;
use Modules\Order\Exceptions\CarrierConfigurationException;
use Modules\Order\Exceptions\ProviderOverrideConflictException;
use Modules\Order\Models\Shipment;
use Modules\Order\Services\Shipment\ProviderAssignmentService;
use Modules\Order\Services\ShipmentService;
use Modules\Order\ValueObjects\TransitionActor;
use Modules\Warehouse\Http\Requests\OverrideShippingProviderRequest;
use Modules\Warehouse\Http\Resources\ProviderOverrideResource;
use Modules\Warehouse\Models\Fulfillment;

/**
 * #148: explicit authorized override of the config-resolved provider on the admin API — parity port of legacy
 * App\Http\Controllers\Api\Admin\ShippingProviderOverrideController (91 lines).
 *
 * Route permission is the coarse gate; WmsAdminController adds object-level warehouse scope. The service owns
 * the AWB guard and audit log.
 */
final class ShippingProviderOverrideController extends WmsAdminController
{
    public function __construct(
        private readonly ShipmentService $shipments,
        private readonly ProviderAssignmentService $assignment,
    ) {}

    public function override(OverrideShippingProviderRequest $request, int $id): JsonResponse
    {
        $shipment = $this->shipments->find($id);
        $this->authorizeWarehouseScope(
            $this->warehouseIdFor($shipment),
            Permission::SHIPPING_PROVIDER_OVERRIDE,
        );

        try {
            $updated = $this->assignment->override(
                $shipment,
                (string) $request->validated('provider'),
                (string) $request->validated('reason'),
                // Authority was already proven by the route permission and
                // warehouse scope above; the service must not re-derive it
                // from ambient auth or legacy order-status permissions.
                TransitionActor::admin($request->user()),
                // #239: the audit client ip is explicit controller input; the
                // service never consults the ambient request() context.
                $request->ip(),
            );
        } catch (ProviderOverrideConflictException) {
            return $this->apiResponse(
                __('message.ERROR.SHIPPING_PROVIDER_AWB_LOCKED'),
                409,
                false,
            );
        } catch (CarrierConfigurationException) {
            return $this->apiResponse(
                __('message.ERROR.SHIPPING_PROVIDER_UNAVAILABLE'),
                422,
                false,
            );
        }

        return $this->apiResponse(
            __('message.MESSAGE.SHIPPING_PROVIDER_OVERRIDDEN'),
            200,
            true,
            ProviderOverrideResource::make($updated),
        );
    }

    /**
     * Order-only labels have no warehouse scope: null fails closed in WarehouseAccess (only manage-warehouse
     * holders cross that boundary). A dangling fulfillment id likewise resolves to null rather than a 404, so
     * write denials stay 403 and no object existence is disclosed.
     */
    private function warehouseIdFor(Shipment $shipment): ?int
    {
        if ($shipment->fulfillment_id === null) {
            return null;
        }

        $warehouseId = Fulfillment::find((int) $shipment->fulfillment_id)?->warehouse_id;

        return $warehouseId === null ? null : (int) $warehouseId;
    }
}

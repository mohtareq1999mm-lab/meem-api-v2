<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Parity port of legacy app/Http/Resources/Wms/ShipmentResource.php (all lines) — the WMS list shape.
 */
class ShipmentResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'order_id' => $this->order_id,
            'fulfillment_id' => $this->fulfillment_id,
            'tracking_number' => $this->tracking_number,
            'courier' => $this->courier,
            'status' => $this->status,
            'shipping_method' => $this->shipping_method,
            'total_weight' => $this->total_weight !== null ? (float) $this->total_weight : null,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

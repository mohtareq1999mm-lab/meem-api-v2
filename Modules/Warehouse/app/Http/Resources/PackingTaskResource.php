<?php

namespace Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of App\Http\Resources\Wms\PackingTaskResource (legacy file, all lines).
class PackingTaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $warehouseId = $this->fulfillment?->warehouse_id ?? $this->packingStation?->warehouse_id;

        return [
            'id' => $this->id,
            'fulfillment_id' => $this->fulfillment_id,
            'warehouse_id' => $warehouseId !== null ? (int) $warehouseId : null,
            'packing_station_id' => $this->packing_station_id,
            'assigned_to' => $this->assigned_to,
            'status' => $this->status,
            'weight' => $this->weight !== null ? (float) $this->weight : null,
            'packed_at' => $this->packed_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

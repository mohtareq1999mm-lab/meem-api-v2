<?php

namespace Modules\Warehouse\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of App\Http\Resources\Wms\WarehouseWorkflowVersionResource (all lines).
class WarehouseWorkflowVersionResource extends JsonResource
{
    /**
     * @param  \Illuminate\Http\Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'version' => (int) $this->id,
            'picking_enabled' => (bool) $this->picking_enabled,
            'packing_enabled' => (bool) $this->packing_enabled,
            'shipping_enabled' => (bool) $this->shipping_enabled,
            'order_received_enabled' => (bool) $this->order_received_enabled,
            'created_by' => $this->created_by,
            'published_at' => $this->published_at,
            'notes' => $this->notes,
            'created_at' => $this->created_at,
        ];
    }
}

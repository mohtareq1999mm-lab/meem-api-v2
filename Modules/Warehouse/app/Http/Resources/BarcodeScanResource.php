<?php

namespace Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of App\Http\Resources\Wms\BarcodeScanResource (all lines).
class BarcodeScanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'kind' => $this->resource['kind'] ?? null,
            'detected_by' => $this->resource['detected_by'] ?? null,
            'data' => $this->resource['data'] ?? [],
        ];
    }
}

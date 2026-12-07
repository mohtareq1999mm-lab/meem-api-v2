<?php

namespace Modules\Warehouse\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * P9-4.1: bounded batch detail. Tasks eager-loaded by the controller;
 * fulfillment references derived from the loaded tasks (no extra queries).
 * No `allowed_actions` (P9-9 owns that).
 */
// Parity port of App\Http\Resources\Wms\BatchDetailResource (legacy file, all lines).
class BatchDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge((new BatchResource($this->resource))->toArray($request), [
            'tasks' => PickingTaskResource::collection($this->whenLoaded('pickingTasks')),
            'notes' => $this->notes,
        ]);
    }
}

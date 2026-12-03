<?php

namespace Modules\Audit\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of Marvel\Http\Resources\ActivityLogResource
// (legacy packages/marvel/src/Http/Resources/ActivityLogResource.php lines 1-32). Only the namespace changes;
// the legacy `@var Activity $this` docblock is dropped because Larastan rejects it (S41).
class ActivityLogResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'log_name' => $this->log_name,
            'description' => $this->description,
            'event' => $this->event,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'causer_type' => $this->causer_type,
            'causer_id' => $this->causer_id,
            'properties' => $this->properties,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

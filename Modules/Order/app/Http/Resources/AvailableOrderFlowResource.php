<?php

namespace Modules\Order\Http\Resources;

use App\Support\LocalizedName;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer-safe Order Flow definition. Parity port of legacy
 * app/Http/Resources/AvailableOrderFlowResource.php (all lines).
 *
 * The single sanitized contract for BOTH frontend discovery endpoints.
 * Internal identifiers (id, flow_id), administrative flags (is_active,
 * is_default) and timestamps are NEVER exposed here.
 */
class AvailableOrderFlowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'shipping_type' => $this->shipping_type,
            'code' => $this->code,
            'name' => LocalizedName::for($this->resource, 'name'),
            'statuses' => $this->when(
                $this->relationLoaded('statuses'),
                fn () => $this->statuses->map(fn ($status) => [
                    'code' => $status->code,
                    'name' => LocalizedName::for($status, 'name'),
                    'sort_order' => (int) $status->pivot->sort_order,
                ])->values()->all(),
                []
            ),
            'inputs' => $this->when(
                $this->relationLoaded('inputs'),
                fn () => $this->inputs->map(fn ($input) => [
                    'key' => $input->key,
                    'label' => LocalizedName::for($input, 'label'),
                    'placeholder' => LocalizedName::for($input, 'placeholder'),
                    'help_text' => LocalizedName::for($input, 'help_text'),
                    'type' => $input->type,
                    'source' => $input->source,
                    'required' => (bool) $input->required,
                    'required_at' => $input->required_at,
                    'sort_order' => (int) $input->sort_order,
                    'validation' => $input->validation,
                ])->values()->all(),
                []
            ),
        ];
    }
}

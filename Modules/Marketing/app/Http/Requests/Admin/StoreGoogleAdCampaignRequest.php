<?php

namespace Modules\Marketing\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * B5: parity port of legacy app/Http/Requests/Admin/StoreGoogleAdCampaignRequest.php (all lines).
 */
class StoreGoogleAdCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'daily_budget' => ['required', 'numeric', 'min:1'],
            'headlines' => ['required', 'array', 'min:3', 'max:15'],
            'headlines.*' => ['required', 'string', 'max:30'],
            'descriptions' => ['required', 'array', 'min:2', 'max:4'],
            'descriptions.*' => ['required', 'string', 'max:90'],
            'product_url' => ['nullable', 'url', 'max:2048'],
        ];
    }
}

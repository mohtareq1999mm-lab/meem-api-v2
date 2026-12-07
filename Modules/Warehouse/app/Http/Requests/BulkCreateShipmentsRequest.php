<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Parity port of legacy app/Http/Requests/Admin/Wms/BulkCreateShipmentsRequest.php (all lines).
 */
final class BulkCreateShipmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'fulfillment_ids' => ['required', 'array', 'min:1', 'max:100'],
            'fulfillment_ids.*' => ['integer', 'min:1'],
            'courier' => ['nullable', 'string', 'max:100'],
            'shipping_method' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}

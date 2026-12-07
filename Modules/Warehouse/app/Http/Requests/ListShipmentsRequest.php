<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Parity port of legacy app/Http/Requests/Admin/Wms/ListShipmentsRequest.php (all lines).
 *
 * fulfillment_id is optional: when present, scopes to that fulfillment. When omitted, scopes to the target
 * warehouse (the user's home warehouse, or a specified warehouse for global readers).
 */
final class ListShipmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'fulfillment_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', 'max:50'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}

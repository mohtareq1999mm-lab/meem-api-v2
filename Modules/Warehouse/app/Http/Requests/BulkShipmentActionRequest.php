<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Parity port of legacy app/Http/Requests/Admin/Wms/BulkShipmentActionRequest.php (all lines).
 */
final class BulkShipmentActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'shipment_ids' => ['required', 'array', 'min:1', 'max:100'],
            'shipment_ids.*' => ['integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}

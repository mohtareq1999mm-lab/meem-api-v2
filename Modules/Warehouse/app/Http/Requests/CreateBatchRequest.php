<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\CreateBatchRequest (legacy file, all lines).
class CreateBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'fulfillment_ids' => ['required_without:order_ids', 'array', 'min:1', 'max:100'],
            'fulfillment_ids.*' => ['integer', 'distinct', 'exists:fulfillments,id'],
            'order_ids' => ['required_without:fulfillment_ids', 'array', 'min:1', 'max:100'],
            'order_ids.*' => ['integer', 'distinct'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            // HTTP accepts wave only; the service keeps its internal string.
            'type' => ['nullable', 'in:wave'],
            'idempotency_key' => ['nullable', 'string', 'min:1', 'max:64'],
        ];
    }
}

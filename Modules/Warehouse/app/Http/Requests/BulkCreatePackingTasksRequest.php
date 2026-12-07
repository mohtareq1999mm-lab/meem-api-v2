<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\BulkCreatePackingTasksRequest (legacy file, all lines).
class BulkCreatePackingTasksRequest extends FormRequest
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
            'fulfillment_ids' => ['required', 'array', 'min:1', 'max:100'],
            'fulfillment_ids.*' => ['integer', 'min:1'],
            'packing_station_id' => ['nullable', 'integer', 'exists:packing_stations,id'],
        ];
    }
}

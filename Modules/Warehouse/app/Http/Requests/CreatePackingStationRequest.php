<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\CreatePackingStationRequest (legacy file, all lines).
class CreatePackingStationRequest extends FormRequest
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
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'code' => ['required', 'string', 'max:50', 'unique:packing_stations,code'],
            'name' => ['required', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:active,inactive,maintenance'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'daily_capacity' => ['nullable', 'integer', 'min:1'],
        ];
    }
}

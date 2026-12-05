<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Warehouse\Models\Location;

// Parity port of App\Http\Requests\Admin\Wms\UpdateLocationRequest (all lines).
class UpdateLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Non-warehouse fields only. warehouse_id is immutable; status moves through activate/deactivate.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $locationId = (int) $this->route('id');

        return [
            'parent_id' => ['nullable', 'integer', 'exists:locations,id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'barcode' => ['nullable', 'string', 'max:255', Rule::unique('locations', 'barcode')->ignore($locationId)],
            'type' => ['nullable', 'in:'.implode(',', array_merge(
                Location::PLACEABLE_TYPES,
                [Location::TYPE_QUARANTINE, Location::TYPE_DAMAGED, Location::TYPE_RETURNS]
            ))],
            'priority' => ['sometimes', 'integer'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}

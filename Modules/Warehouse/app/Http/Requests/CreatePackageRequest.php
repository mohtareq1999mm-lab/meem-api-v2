<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\CreatePackageRequest (legacy file, all lines).
class CreatePackageRequest extends FormRequest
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
            'fulfillment_id' => ['required', 'integer', 'min:1'],
            'packing_task_id' => ['nullable', 'integer', 'min:1'],
            'weight' => ['nullable', 'numeric', 'gt:0'],
            'dimensions' => ['nullable', 'array', 'min:1'],
            'dimensions.*' => ['numeric'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

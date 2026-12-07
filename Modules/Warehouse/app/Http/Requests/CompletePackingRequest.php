<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\CompletePackingRequest (legacy file, all lines).
class CompletePackingRequest extends FormRequest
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
            'weight' => ['required', 'numeric', 'gt:0'],
            'dimensions' => ['required', 'array', 'min:1'],
            'dimensions.*' => ['numeric'],
            'materials' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}

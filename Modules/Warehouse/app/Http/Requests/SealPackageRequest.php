<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\SealPackageRequest (legacy file, all lines).
class SealPackageRequest extends FormRequest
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
            'weight' => ['nullable', 'numeric', 'gt:0'],
            'dimensions' => ['nullable', 'array', 'min:1'],
            'dimensions.*' => ['numeric'],
        ];
    }
}

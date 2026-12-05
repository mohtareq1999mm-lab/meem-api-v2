<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\ProductImportRequest
// (legacy packages/marvel/src/Http/Requests/ProductImportRequest.php lines 1-34).

class ProductImportRequest extends FormRequest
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
            'file' => [
                'required',
                'file',
                'mimes:xlsx,xls,ods',
                'max:20480',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('message.IMPORT.VALIDATION.FILE_REQUIRED'),
            'file.mimes' => __('message.IMPORT.VALIDATION.FILE_MIMES'),
            'file.max' => __('message.IMPORT.VALIDATION.FILE_MAX'),
        ];
    }
}

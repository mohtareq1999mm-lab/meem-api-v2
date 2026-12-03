<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\BrandsReorderRequest
// (legacy packages/marvel/src/Http/Requests/BrandsReorderRequest.php lines 9-27).
class BrandsReorderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'brands' => ['required', 'array'],
            'brands.*' => ['required', 'integer', 'exists:brands,id'],
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator);
    }
}

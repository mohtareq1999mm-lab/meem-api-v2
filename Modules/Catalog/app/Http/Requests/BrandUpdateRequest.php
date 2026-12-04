<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\BrandUpdateRequest
// (legacy packages/marvel/src/Http/Requests/BrandUpdateRequest.php lines 10-46).
// K6b restores the `products` / `products.*` rules (K1 S2 / K2 S5).
class BrandUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $id = $this->route('brand');

        return [
            'name' => ['sometimes', 'array'],
            'name.*' => ['sometimes', 'string', UniqueTranslationRule::for('brands')->ignore($id)],
            'image-desktop' => ['sometimes', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
            'image-mobile' => ['sometimes', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
            'details' => ['sometimes', 'array'],
            'details.*' => ['required_with:details', 'string', 'min:3', 'max:2500'],
            'status' => ['sometimes', 'in:1,0'],
            'products' => 'sometimes|array',
            'products.*' => 'integer|exists:products,id',
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator);
    }
}

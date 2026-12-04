<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\BrandCreateRequest
// (legacy packages/marvel/src/Http/Requests/BrandCreateRequest.php lines 10-45).
// K6b restores the `products` / `products.*` rules (K1 S2 / K2 S5).
class BrandCreateRequest extends FormRequest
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
        return [
            'name' => ['required', 'array'],
            'name.*' => ['required', 'string', UniqueTranslationRule::for('brands', 'name')],
            'image-desktop' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
            'image-mobile' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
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

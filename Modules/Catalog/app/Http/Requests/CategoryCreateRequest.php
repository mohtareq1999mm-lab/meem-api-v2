<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\CategoryCreateRequest
// (legacy packages/marvel/src/Http/Requests/CategoryCreateRequest.php lines 12-64).
// K6b restores the `products` / `products.*` rules (K1 S2 / K2 S5).
class CategoryCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('active_nav')) {
            $val = $this->input('active_nav');
            if (is_string($val)) {
                $lower = strtolower($val);
                if (in_array($lower, ['1', 'true', 'on', 'yes'], true)) {
                    $this->merge(['active_nav' => true]);
                } elseif (in_array($lower, ['0', 'false', 'off', 'no'], true)) {
                    $this->merge(['active_nav' => false]);
                }
            } elseif (is_int($val)) {
                $this->merge(['active_nav' => $val === 1]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'array'],
            'name.*' => ['required', 'string', UniqueTranslationRule::for('categories', 'name')],
            'image-desktop' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
            'image-mobile' => ['required', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'details' => ['sometimes', 'string', 'min:3', 'max:2500'],
            'active_nav' => ['sometimes', 'boolean'],
            'products' => 'sometimes|array',
            'products.*' => 'exists:products,id',
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator);
    }
}

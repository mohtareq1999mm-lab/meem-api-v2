<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Services\CategoryHierarchyService;

// Parity port of Marvel\Http\Requests\CategoryUpdateRequest
// (legacy packages/marvel/src/Http/Requests/CategoryUpdateRequest.php lines 13-84).
// K6b restores the `products` / `products.*` rules (K1 S2 / K2 S5).
class CategoryUpdateRequest extends FormRequest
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
        $id = $this->route('id') ?? $this->route('category') ?? $this->input('id');

        return [
            'name' => ['sometimes', 'array'],
            'name.*' => ['sometimes', 'string', UniqueTranslationRule::for('categories')->ignore($id)],
            'image-desktop' => ['sometimes', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
            'image-mobile' => ['sometimes', 'file', 'mimes:jpeg,png,jpg,gif,svg,webp', 'max:2048'],
            'parent_id' => [
                'nullable',
                'integer',
                'exists:categories,id',
                function ($attribute, $value, $fail) use ($id) {
                    if ($value === null || $id === null) {
                        return;
                    }

                    if (app(CategoryHierarchyService::class)->createsCycle((int) $id, (int) $value)) {
                        $fail(__('message.ERROR.CATEGORY_CIRCULAR_REFERENCE'));
                    }
                },
            ],
            'details' => ['sometimes', 'string', 'min:3', 'max:2500'],
            'active_nav' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:0,1'],
            'products' => 'sometimes|array',
            'products.*' => 'exists:products,id',
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator);
    }
}

<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\AttributeCreateRequest
// (legacy packages/marvel/src/Http/Requests/AttributeCreateRequest.php lines 11-56).
class AttributeCreateRequest extends FormRequest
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
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:50', UniqueTranslationRule::for('attributes')],
            'name.ar' => ['required', 'string', 'min:2', 'max:50', UniqueTranslationRule::for('attributes')],

            'values' => ['sometimes', 'array'],
            'values.*' => ['sometimes', 'array'],
            'values.*.value' => ['required', 'array'],
            'values.*.value.en' => ['required', 'string', 'min:2', 'max:50'],
            'values.*.value.ar' => ['required', 'string', 'min:2', 'max:50'],
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator);
    }
}

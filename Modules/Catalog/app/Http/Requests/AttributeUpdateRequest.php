<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\AttributeUpdateRequest
// (legacy packages/marvel/src/Http/Requests/AttributeUpdateRequest.php lines 13-112).
class AttributeUpdateRequest extends FormRequest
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
        $id = $this->route('attribute');

        return [
            'name' => ['sometimes', 'array'],
            'name.en' => ['sometimes', 'string', 'min:2', 'max:50', UniqueTranslationRule::for('attributes')->ignore($id)],
            'name.ar' => ['sometimes', 'string', 'min:2', 'max:50', UniqueTranslationRule::for('attributes')->ignore($id)],

            'values' => ['sometimes', 'array'],
            'values.*' => ['sometimes', 'array'],
            'values.*.value' => ['required_with:values.*', 'array'],
            'values.*.value.en' => ['required_with:values.*.value', 'string', 'min:2', 'max:50'],
            'values.*.value.ar' => ['required_with:values.*.value', 'string', 'min:2', 'max:50'],
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator);
    }
}

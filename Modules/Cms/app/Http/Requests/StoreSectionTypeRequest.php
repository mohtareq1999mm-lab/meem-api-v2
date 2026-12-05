<?php

namespace Modules\Cms\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\StoreSectionTypeRequest
// (legacy packages/marvel/src/Http/Requests/StoreSectionTypeRequest.php).
// Note: legacy never routes store/update/destroy for section-types (the apiResource excludes
// them), so this request is dead code there; ported for parity with the controller methods.
class StoreSectionTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => 'required|string|max:100|unique:section_types,type',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

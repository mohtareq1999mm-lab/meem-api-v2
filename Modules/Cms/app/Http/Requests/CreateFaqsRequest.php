<?php

namespace Modules\Cms\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\CreateFaqsRequest
// (legacy packages/marvel/src/Http/Requests/CreateFaqsRequest.php lines 10-32).
// Quirk pinned: no uniqueness rule on create (the update request has one).
class CreateFaqsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'faq_title' => ['required', 'array'],
            'faq_title.*' => ['required', 'string', 'min:3', 'max:1000'],
            'faq_description' => ['required', 'array'],
            'faq_description.*' => ['required', 'string', 'min:3', 'max:1000'],
            'status' => ['sometimes', 'in:1,0'],
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

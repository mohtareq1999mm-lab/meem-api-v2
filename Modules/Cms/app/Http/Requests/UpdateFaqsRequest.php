<?php

namespace Modules\Cms\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\UpdateFaqsRequest
// (legacy packages/marvel/src/Http/Requests/UpdateFaqsRequest.php lines 11-34).
class UpdateFaqsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'faq_title' => ['sometimes', 'array'],
            'faq_title.*' => ['sometimes', 'string', 'min:3', 'max:1000', UniqueTranslationRule::for('faqs', 'faq_title')->ignore($this->route('faq'))],
            'faq_description' => ['sometimes', 'array'],
            'faq_description.*' => ['sometimes', 'string', 'min:3', 'max:1000', UniqueTranslationRule::for('faqs', 'faq_description')->ignore($this->route('faq'))],
            'status' => ['sometimes', 'in:0,1'],
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

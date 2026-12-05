<?php

namespace Modules\Cms\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\StoreContentPageRequest
// (legacy packages/marvel/src/Http/Requests/StoreContentPageRequest.php).
class StoreContentPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => 'required|array',
            'title.en' => 'required|string|max:30',
            'title.*' => ['nullable', 'string', 'max:30', UniqueTranslationRule::for('content_pages', 'title')],
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

<?php

namespace Modules\Cms\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\SliderCreateRequest
// (legacy packages/marvel/src/Http/Requests/SliderCreateRequest.php lines 11-46).
// The legacy file imports CodeZero\UniqueTranslationRule (no such class); the real package class is used.
class SliderCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title.*' => 'required|array',
            'title.en' => ['required', 'string', UniqueTranslationRule::for('sliders', 'title')],
            'title.ar' => ['required', 'string', UniqueTranslationRule::for('sliders', 'title')],
            'image_desktop' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_mobile' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'status' => 'sometimes | in:1,0',
            'products' => 'sometimes|array',
            'products.*' => 'exists:products,id',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

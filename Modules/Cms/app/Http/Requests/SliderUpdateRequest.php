<?php

namespace Modules\Cms\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\SliderUpdateRequest
// (legacy packages/marvel/src/Http/Requests/SliderUpdateRequest.php lines 11-46).
class SliderUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('slider');

        return [
            'title' => 'sometimes|array',
            'title.en' => ['sometimes', 'string', UniqueTranslationRule::for('sliders', 'title')->ignore($id)],
            'title.ar' => ['sometimes', 'string', UniqueTranslationRule::for('sliders', 'title')->ignore($id)],
            'image_desktop' => 'sometimes|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
            'image_mobile' => 'sometimes|image|mimes:jpeg,png,jpg,gif,webp|max:2048',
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

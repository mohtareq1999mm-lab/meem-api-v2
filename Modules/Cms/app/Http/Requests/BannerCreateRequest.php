<?php

namespace Modules\Cms\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\BannerCreateRequest
// (legacy packages/marvel/src/Http/Requests/BannerCreateRequest.php lines 10-82).
class BannerCreateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'array'],

            'title.en' => [
                'required',
                'string',
                'max:255',
                'min:3',
                UniqueTranslationRule::for('banners', 'title'),
            ],

            'title.ar' => [
                'required',
                'string',
                'max:255',
                'min:3',
                UniqueTranslationRule::for('banners', 'title'),
            ],

            'description' => ['required', 'array'],

            'description.en' => [
                'nullable',
                'string',
                'max:500',
                'min:5',
                UniqueTranslationRule::for('banners', 'description'),
            ],

            'description.ar' => [
                'nullable',
                'string',
                'max:500',
                'min:5',
                UniqueTranslationRule::for('banners', 'description'),
            ],

            'image_desktop' => [
                'required',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:2048',
            ],

            'image_mobile' => [
                'required',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:2048',
            ],
            'status' => ['sometimes', 'in:0,1'],
            'products' => 'sometimes|array',
            'products.*' => 'exists:products,id',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

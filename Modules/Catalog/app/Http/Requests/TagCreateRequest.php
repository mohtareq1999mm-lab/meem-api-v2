<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\TagCreateRequest
// (legacy packages/marvel/src/Http/Requests/TagCreateRequest.php lines 12-48).
class TagCreateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['array', 'required'],
            'name.*' => ['string', 'max:150', 'required', UniqueTranslationRule::for('tags')],
            'products' => ['nullable', 'array'],
            'products.*' => ['integer', 'exists:products,id'],
            'icon' => ['nullable', 'string'],
            'image' => ['nullable', 'image'],
        ];
    }
}

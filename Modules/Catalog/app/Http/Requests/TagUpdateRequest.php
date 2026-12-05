<?php

namespace Modules\Catalog\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\TagUpdateRequest
// (legacy packages/marvel/src/Http/Requests/TagUpdateRequest.php lines 12-48).
class TagUpdateRequest extends FormRequest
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
            'name' => ['array', 'sometimes'],
            'name.*' => ['string', 'max:150', 'sometimes', UniqueTranslationRule::for('tags', 'name')->ignore($this->route('tag'))],
            'products' => ['nullable', 'array'],
            'products.*' => ['integer', 'exists:products,id'],
            'icon' => ['nullable', 'string'],
            'image' => ['nullable', 'image'],
        ];
    }
}

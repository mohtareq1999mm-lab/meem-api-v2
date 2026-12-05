<?php

namespace Modules\Cms\Http\Requests;

use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\UpdateContentPageRequest
// (legacy packages/marvel/src/Http/Requests/UpdateContentPageRequest.php).
class UpdateContentPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => 'sometimes|array',
            'title.*' => ['sometimes', 'string', 'max:30', UniqueTranslationRule::for('content_pages', 'title')->ignore($this->route('content_page'))],
            'is_active' => 'sometimes|in:0,1',
        ];
    }
}

<?php

namespace Modules\Cms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\AttachSectionsRequest
// (legacy packages/marvel/src/Http/Requests/AttachSectionsRequest.php).
class AttachSectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // allow an empty array and ensure the field is present
            'sections' => 'present|array',
            'sections.*' => 'integer|exists:sections,id',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('sections') || $this->input('sections') === null) {
            $this->merge(['sections' => []]);
        }
    }
}

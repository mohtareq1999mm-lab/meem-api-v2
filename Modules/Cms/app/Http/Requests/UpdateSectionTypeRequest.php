<?php

namespace Modules\Cms\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\UpdateSectionTypeRequest
// (legacy packages/marvel/src/Http/Requests/UpdateSectionTypeRequest.php).
// Also unrouted in legacy (see StoreSectionTypeRequest note).
class UpdateSectionTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => 'sometimes|string|max:100|unique:section_types,type,'.$this->route('section_type')->id,
        ];
    }
}

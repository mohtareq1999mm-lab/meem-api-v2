<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\RecordPickRequest (legacy file, all lines).
class RecordPickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // Device op sequence for replay protection (mirrors ConfirmPickRequest):
            // a retried request with an already-applied op_seq returns the
            // current state instead of double-counting picked quantity.
            'op_seq' => ['nullable', 'integer', 'min:0'],
            'override' => ['sometimes', 'boolean'],
        ];
    }
}

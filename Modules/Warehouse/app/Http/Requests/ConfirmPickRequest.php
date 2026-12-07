<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\ConfirmPickRequest (legacy file, all lines).
class ConfirmPickRequest extends FormRequest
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
            // Scanner payload: WHERE (location barcode/code), WHAT (product
            // or variant SKU), HOW MUCH, plus the device op sequence for
            // replay protection. All business validation lives in
            // PickingExecutionService::confirm.
            'location' => ['required', 'string', 'max:255'],
            // Accepts product ID (integer) or barcode/SKU (string).
            'product' => ['required'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'op_seq' => ['nullable', 'integer', 'min:0'],
            'override' => ['sometimes', 'boolean'],
        ];
    }
}

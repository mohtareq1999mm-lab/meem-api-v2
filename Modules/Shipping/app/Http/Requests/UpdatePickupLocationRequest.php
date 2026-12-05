<?php

namespace Modules\Shipping\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\UpdatePickupLocationRequest
// (legacy packages/marvel/src/Http/Requests/UpdatePickupLocationRequest.php, all lines).
class UpdatePickupLocationRequest extends FormRequest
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
            'store_name' => ['sometimes', 'string', 'max:255'],
            'address' => ['sometimes', 'string'],
            'phone' => ['sometimes', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'latitude' => ['nullable', 'string', 'max:50'],
            'longitude' => ['nullable', 'string', 'max:50'],
            'working_hours' => ['nullable', 'array'],
            'working_hours.*.day.ar' => ['required_with:working_hours', 'string'],
            'working_hours.*.day.en' => ['required_with:working_hours', 'string'],
            'working_hours.*.open' => ['required_with:working_hours', 'string'],
            'working_hours.*.close' => ['required_with:working_hours', 'string'],
            'status' => ['sometimes', 'in:1,0'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}

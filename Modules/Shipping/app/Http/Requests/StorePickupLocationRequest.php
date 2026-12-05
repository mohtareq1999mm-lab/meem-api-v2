<?php

namespace Modules\Shipping\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\StorePickupLocationRequest
// (legacy packages/marvel/src/Http/Requests/StorePickupLocationRequest.php, all lines).
class StorePickupLocationRequest extends FormRequest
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
            'store_name' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string'],
            'phone' => ['required', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'latitude' => ['nullable', 'string', 'max:50'],
            'longitude' => ['nullable', 'string', 'max:50'],
            'working_hours' => ['nullable', 'array'],
            'working_hours.*.day' => ['required_with:working_hours', 'array'],
            'working_hours.*.day.*' => ['required_with:working_hours', 'string'],
            'working_hours.*.open' => ['required_with:working_hours', 'string'],
            'working_hours.*.close' => ['required_with:working_hours', 'string'],
            'status' => ['sometimes', 'in:1,0'],
            'display_order' => ['sometimes', 'integer', 'min:0'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}

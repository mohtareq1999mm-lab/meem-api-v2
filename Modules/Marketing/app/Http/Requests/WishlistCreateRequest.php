<?php

namespace Modules\Marketing\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Product\Models\Product;

// Parity port of Marvel\Http\Requests\WishlistCreateRequest (legacy file, all lines).
class WishlistCreateRequest extends FormRequest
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
            'product_id' => ['required', 'exists:'.Product::class.',id'],
            'product_variant_id' => [
                Rule::requiredIf(function () {
                    $product = Product::find(request('product_id'));

                    return $product && $product->variations()->exists();
                }),
                'integer',
                'exists:product_variants,id',
            ],
        ];
    }

    public function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator);
    }
}

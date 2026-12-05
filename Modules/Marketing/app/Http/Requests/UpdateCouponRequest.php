<?php

namespace Modules\Marketing\Http\Requests;

use App\Enums\DiscountType;
use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Parity port of Marvel\Http\Requests\UpdateCouponRequest
// (legacy packages/marvel/src/Http/Requests/UpdateCouponRequest.php, all lines).
class UpdateCouponRequest extends FormRequest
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
            'name' => 'sometimes|array',
            'name.*' => ['required_with:name', UniqueTranslationRule::for('coupons', 'name')->ignore($this->route('coupon'))],
            'image-desktop' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp,gif'],
            'image-mobile' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp,gif'],
            'border_color' => ['nullable', 'string', 'max:50'],
            'borderless' => ['sometimes', 'in:1,0'],
            'discount' => 'sometimes|numeric|min:0',
            'discount_type' => ['sometimes', Rule::in(DiscountType::getValues())],
            'max_discount_amount' => [
                'required_if:discount_type,percentage',
                'numeric',
                'min:1',
            ],
            'start_date' => 'sometimes|date_format:Y-m-d',
            'end_date' => 'sometimes|date_format:Y-m-d|after_or_equal:start_date',
            'limiter' => 'nullable|integer|min:0',
            'status' => 'sometimes|in:1,0',
            'is_public' => 'sometimes|boolean',
        ];
    }
}

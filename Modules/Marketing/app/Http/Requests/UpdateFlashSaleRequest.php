<?php

namespace Modules\Marketing\Http\Requests;

use App\Enums\FlashSaleType;
use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Parity port of Marvel\Http\Requests\UpdateFlashSaleRequest
// (legacy packages/marvel/src/Http/Requests/UpdateFlashSaleRequest.php, all lines).
class UpdateFlashSaleRequest extends FormRequest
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
        $id = $this->route('flash_sale');

        return [
            'title' => ['sometimes', 'array'],
            'title.*' => ['sometimes', 'string', 'min:3', 'max:70', UniqueTranslationRule::for('flash_sales', 'title')->ignore($id)],
            'description' => ['sometimes', 'array'],
            'description.*' => ['sometimes', 'string', 'max:1000'],
            'image-desktop' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp,gif'],
            'image-mobile' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp,gif'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
            'type' => ['sometimes', Rule::in(FlashSaleType::getValues())],
            'discount' => ['sometimes', 'numeric', 'min:0'],
            'max_discount_amount' => [
                'required_if:type,percentage',
                'numeric',
                'min:1',
            ],
            'status' => ['sometimes', 'in:1,0'],
            'products' => 'sometimes|array',
            'products.*' => 'integer|exists:products,id',
        ];
    }
}

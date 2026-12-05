<?php

namespace Modules\Marketing\Http\Requests;

use App\Enums\FlashSaleType;
use CodeZero\UniqueTranslation\UniqueTranslationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Parity port of Marvel\Http\Requests\CreateFlashSaleRequest
// (legacy packages/marvel/src/Http/Requests/CreateFlashSaleRequest.php, all lines).
class CreateFlashSaleRequest extends FormRequest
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
            'title' => ['required', 'array'],
            'title.*' => ['required', 'string', 'min:3', 'max:70', UniqueTranslationRule::for('flash_sales', 'title')],
            'description' => ['required', 'array'],
            'description.*' => ['required', 'string', 'max:1000'],
            'image-desktop' => ['required', 'image', 'mimes:jpeg,png,jpg,webp,gif'],
            'image-mobile' => ['required', 'image', 'mimes:jpeg,png,jpg,webp,gif'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'type' => ['required', Rule::in(FlashSaleType::getValues())],
            'discount' => ['required', 'numeric', 'min:0'],
            'max_discount_amount' => [
                'required_if:type,percentage',
                'numeric',
                'min:1',
            ],
            'status' => ['required', 'in:1,0'],
            'products' => 'sometimes|array',
            'products.*' => 'integer|exists:products,id',
        ];
    }
}

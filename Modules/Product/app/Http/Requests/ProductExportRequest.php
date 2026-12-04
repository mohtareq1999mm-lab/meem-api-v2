<?php

namespace Modules\Product\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\ProductExportRequest
// (legacy packages/marvel/src/Http/Requests/ProductExportRequest.php lines 1-24).
class ProductExportRequest extends FormRequest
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
            'status' => 'sometimes|boolean',
            'product_type' => 'sometimes|string|in:simple,variable',
            'item_type' => 'sometimes|string|in:PHYSICAL,DIGITAL',
            'category_id' => 'sometimes|integer|exists:categories,id',
            'brand_id' => 'sometimes|integer|exists:brands,id',
        ];
    }
}

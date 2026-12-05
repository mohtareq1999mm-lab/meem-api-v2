<?php

declare(strict_types=1);

namespace Modules\Marketing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Parity port of App\Http\Requests\FlashSaleIndexRequest
// (legacy app/Http/Requests/FlashSaleIndexRequest.php, all lines).
class FlashSaleIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'order' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}

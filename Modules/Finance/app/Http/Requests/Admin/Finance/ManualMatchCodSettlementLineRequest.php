<?php

namespace Modules\Finance\Http\Requests\Admin\Finance;

use Illuminate\Foundation\Http\FormRequest;

class ManualMatchCodSettlementLineRequest extends FormRequest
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
            'order_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}

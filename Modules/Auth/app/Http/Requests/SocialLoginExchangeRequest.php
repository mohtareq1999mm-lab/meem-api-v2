<?php

namespace Modules\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\SocialLoginExchangeRequest
// (legacy packages/marvel/src/Http/Requests/SocialLoginExchangeRequest.php lines 1-20).
class SocialLoginExchangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64'],
        ];
    }
}

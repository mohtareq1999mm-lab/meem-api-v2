<?php

namespace Modules\Shipping\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

// Parity port of Marvel\Http\Requests\BulkStatusRequest
// (legacy packages/marvel/src/Http/Requests/BulkStatusRequest.php lines 1-45).
// The legacy request resolves the target table from the request path. Countries and
// governorates reach this request from the Geo module (ADR 0040); shipping prices use it here.
class BulkStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $table = $this->resolveTable();

        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1', 'distinct', "exists:{$table},id"],
            'status' => ['required', 'in:0,1'],
        ];
    }

    private function resolveTable(): string
    {
        $path = $this->path();

        if (str_contains($path, 'governorates')) {
            return 'governorates';
        }

        if (str_contains($path, 'shipping-prices')) {
            return 'shipping_prices';
        }

        return 'countries';
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

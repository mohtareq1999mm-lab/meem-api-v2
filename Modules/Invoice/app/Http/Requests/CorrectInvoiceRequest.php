<?php

declare(strict_types=1);

namespace Modules\Invoice\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Parity port of legacy app/Http/Requests/Invoice/CorrectInvoiceRequest.php (all lines): the reason is
 * mandatory, the overrides are an optional map of snapshot paths with per-field bounds.
 */
class CorrectInvoiceRequest extends FormRequest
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
            'reason' => 'required|string|max:500',
            'overrides' => 'nullable|array',
            'overrides.total' => 'nullable|numeric|min:0',
            'overrides.amount_paid' => 'nullable|numeric|min:0',
            'overrides.shipping_price' => 'nullable|numeric|min:0',
            'overrides.customer.name' => 'nullable|string|max:255',
            'overrides.customer.email' => 'nullable|email|max:255',
            'overrides.customer.phone' => 'nullable|string|max:50',
            'overrides.billing_address' => 'nullable|array',
            'overrides.shipping_address' => 'nullable|array',
            'overrides.notes' => 'nullable|string',
        ];
    }
}

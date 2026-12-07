<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Parity port of legacy app/Http/Requests/Admin/Wms/CreateShipmentRequest.php (all lines).
 *
 * Only safe label fields are accepted: status/tracking/ids are owned by the service. The idempotency key scopes
 * to (fulfillment, key) — same key + same fulfillment replays the same row, same key + different fulfillment is
 * refused loudly by the service.
 */
final class CreateShipmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'courier' => ['nullable', 'string', 'max:255'],
            'shipping_method' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'destination_address' => ['nullable', 'array'],
            'idempotency_key' => ['nullable', 'string', 'max:255'],
        ];
    }
}

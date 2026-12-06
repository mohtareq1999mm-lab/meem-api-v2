<?php

declare(strict_types=1);

namespace Modules\Order\Http\Requests\Shipment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Modules\Order\Enums\ShipmentStatus;

/**
 * Parity port of legacy app/Http/Requests/Shipment/UpdateShipmentStatusRequest.php (all lines).
 */
class UpdateShipmentStatusRequest extends FormRequest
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
            'status' => ['required', new Enum(ShipmentStatus::class)],
            'notes' => 'nullable|string|max:2000',
        ];
    }
}

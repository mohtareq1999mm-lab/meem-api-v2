<?php

declare(strict_types=1);

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Order\Enums\ShipmentStatus;

/**
 * Parity port of legacy app/Http/Requests/Admin/Wms/ManualShipmentCorrectionRequest.php (all lines).
 */
final class ManualShipmentCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string,mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(array_column(ShipmentStatus::cases(), 'value'))],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }
}

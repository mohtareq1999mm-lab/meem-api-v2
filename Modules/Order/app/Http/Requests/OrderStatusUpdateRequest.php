<?php

declare(strict_types=1);

namespace Modules\Order\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Order\Services\OrderFlowService;

/**
 * Single-order status mutation contract — parity port of legacy
 * packages/marvel/src/Http/Requests/OrderStatusUpdateRequest.php (all lines).
 *
 * The catalog codes are the request-level allow list; the service layer enforces which of them the order's
 * flow actually permits next, and flow-input failures return 422 with the status unchanged.
 */
class OrderStatusUpdateRequest extends FormRequest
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
            'status' => [
                'required',
                'string',
                Rule::in(OrderFlowService::ALL_STATUS_CODES),
            ],
            // Dynamic flow inputs for transition-gated inputs (e.g. customs_reference for
            // transition:customs_clearance). Validated inside OrderTransitionService.
            'flow_values' => ['nullable', 'array'],
        ];
    }
}

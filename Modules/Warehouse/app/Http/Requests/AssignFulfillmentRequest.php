<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\AssignFulfillmentRequest (legacy file, all lines).
class AssignFulfillmentRequest extends FormRequest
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
            // The assignee — never the actor. Actor identity always comes
            // from the authenticated context (FulfillmentController).
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }
}

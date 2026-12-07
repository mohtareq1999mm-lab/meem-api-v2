<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\AssignBatchRequest (legacy file, all lines).
class AssignBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            // The assignee — never the actor (always auth()->id()).
            'user_id' => ['required', 'integer', 'exists:users,id'],
            // Explicit reassignment intent: requires batch.manage authority
            // (checked in-controller). Absent/false preserves first-winner 409.
            'reassign' => ['nullable', 'boolean'],
        ];
    }
}

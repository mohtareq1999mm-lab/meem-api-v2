<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\BatchCommandRequest (legacy file, all lines).
class BatchCommandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reason-carrying batch commands (cancel, retry). Assignment carries
     * user_id instead — see AssignBatchRequest.
     */
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }
}

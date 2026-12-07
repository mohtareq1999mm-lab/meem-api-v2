<?php

namespace Modules\Warehouse\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of App\Http\Requests\Admin\Wms\AssignPackingTaskRequest (legacy file, all lines).
class AssignPackingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The assignee is always the authenticated caller (actor forgery
     * impossible: no user_id field). The station must belong to the
     * fulfillment's warehouse — enforced by PackingService (422).
     */
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'station_id' => ['required', 'integer', 'min:1'],
        ];
    }
}

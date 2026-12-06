<?php

declare(strict_types=1);

namespace Modules\Order\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Parity port of legacy app/Http/Requests/Admin/Wms/BatchCommandRequest.php (all lines).
 *
 * Reason-carrying batch commands (cancel, retry).
 */
class BatchCommandRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:1', 'max:2000'],
        ];
    }
}

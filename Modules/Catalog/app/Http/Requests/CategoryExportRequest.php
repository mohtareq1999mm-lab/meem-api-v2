<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Parity port of Marvel\Http\Requests\CategoryExportRequest
// (legacy packages/marvel/src/Http/Requests/CategoryExportRequest.php).

class CategoryExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [];
    }
}

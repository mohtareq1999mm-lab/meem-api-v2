<?php

namespace Modules\Cms\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Modules\Cms\Services\SectionTypeService;

// Parity port of Marvel\Http\Requests\UpdateSectionRequest
// (legacy packages/marvel/src/Http/Requests/UpdateSectionRequest.php).
// Quirk kept: when with_product is absent from the payload the rule reads the section's own
// with_product attribute, which the legacy schema never stores, so it always falls back to false.
class UpdateSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('type') === 'hero') {
            app(SectionTypeService::class)->ensureHeroTypeExists();
        }

        foreach (['is_active', 'title_visible'] as $boolField) {
            if ($this->has($boolField) && is_bool($this->input($boolField))) {
                $this->merge([$boolField => $this->input($boolField) ? 1 : 0]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'type' => 'sometimes|string|max:100|exists:section_types,type',
            'title' => 'sometimes|array',
            'title.*' => ['sometimes', 'string', 'max:50'],
            'order' => 'sometimes|integer',
            'is_active' => 'sometimes|in:0,1',
            'title_visible' => 'sometimes|in:0,1',
            'setting' => 'nullable|array',
            'setting.front' => 'nullable|array',
            'setting.back' => 'nullable|array',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $withProduct = $this->input('with_product');

            if (is_null($withProduct)) {
                $section = $this->route('section');
                if ($section) {
                    $withProduct = $section->with_product ?? false;
                }
            }

            if ($withProduct) {
                $setting = $this->input('setting', []);
                $back = $setting['back'] ?? [];
                $allowedKeys = ['slug'];
                $extraKeys = array_diff(array_keys($back), $allowedKeys);

                if (! empty($extraKeys)) {
                    $validator->errors()->add('setting.back', 'When with_product is true, only "slug" is allowed in setting.back.');
                }
            }
        });
    }

    public function failedValidation(Validator $validator)
    {
        throw new ValidationException($validator);
    }
}

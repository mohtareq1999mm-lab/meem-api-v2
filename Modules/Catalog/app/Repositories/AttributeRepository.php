<?php

namespace Modules\Catalog\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Catalog\Models\Attribute;
use Modules\Catalog\Models\AttributeValue;
use Modules\Catalog\Support\Slug;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\AttributeRepository
// (legacy packages/marvel/src/Database/Repositories/AttributeRepository.php lines 18-109).
//
// Deviation S4 (docs/specs/catalog/tickets/K3-attributes.md): the Prettus
// BaseRepository base class is not ported (ADR 0024).
class AttributeRepository
{
    /**
     * Legacy `$dataArray`: the only request keys that reach the model.
     */
    protected array $dataArray = [
        'name',
        'slug',
    ];

    /**
     * @return Builder<Attribute>
     */
    public function query(): Builder
    {
        return Attribute::query();
    }

    public function findOrFail(int|string $id): Attribute
    {
        return Attribute::query()->findOrFail($id);
    }

    public function storeAttribute(Request $request): Attribute
    {
        try {
            DB::beginTransaction();
            $request['slug'] = $this->makeSlug($request);
            $attribute = Attribute::query()->create($request->only($this->dataArray));
            if (isset($request['values']) && count((array) $request['values'])) {
                foreach ($request['values'] as $value) {
                    AttributeValue::create([
                        'value' => $value['value'],
                        'attribute_id' => $attribute->id,
                    ]);
                }
            }
            DB::commit();

            return $attribute->load(['values']);
        } catch (\Throwable $th) {
            DB::rollBack();
            throw new HttpException(400, COULD_NOT_CREATE_THE_RESOURCE);
        }
    }

    public function updateAttribute(Request $request, Attribute $attribute): Attribute
    {
        try {
            DB::beginTransaction();

            $request['slug'] = $this->makeSlug($request, 'slug', $attribute->id);

            $attribute->update($request->only($this->dataArray));
            if (isset($request['values']) && count((array) $request['values'])) {
                $existingValues = $attribute->values()->get()->keyBy('slug');
                $incomingSlugs = [];

                foreach ($request['values'] as $value) {
                    $valueContent = $value['value'] ?? '';
                    $slugSource = is_array($valueContent)
                        ? ($valueContent['en'] ?? reset($valueContent))
                        : $valueContent;
                    $slug = Str::slug((string) $slugSource);
                    $incomingSlugs[] = $slug;

                    if (! isset($existingValues[$slug])) {
                        AttributeValue::create([
                            'value' => $valueContent,
                            'attribute_id' => $attribute->id,
                        ]);
                    }
                }

                $attribute->values()->whereNotIn('slug', $incomingSlugs)->delete();
            }

            DB::commit();

            return Attribute::query()->with(['values'])->findOrFail($attribute->id);
        } catch (\Throwable $th) {
            DB::rollBack();
            throw new HttpException(400, COULD_NOT_UPDATE_THE_RESOURCE);
        }
    }

    public function makeSlug(Request $request, string $key = '', ?int $update = null): string
    {
        $slugText = match (true) {
            ! empty($request->slug) => $request->slug,
            ! empty($request->name) => $request->name,
            ! empty($request->title) => $request->title,
            ! empty($request[$key]) => $request[$key],
            default => 'auto-generated-string',
        };

        if (is_array($slugText)) {
            $slugText = $slugText['en'] ?? reset($slugText);
        }

        if (empty($key)) {
            return Slug::make(slugText: (string) $slugText, model: Attribute::class, update: $update);
        }

        return Slug::make(slugText: (string) $slugText, model: Attribute::class, key: $key, update: $update);
    }
}

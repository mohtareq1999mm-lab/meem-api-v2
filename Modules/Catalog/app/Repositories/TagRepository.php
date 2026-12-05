<?php

namespace Modules\Catalog\Repositories;

use App\Traits\MediaManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Catalog\Support\Slug;
use Modules\Product\Models\Tag;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\TagRepository
// (legacy packages/marvel/src/Database/Repositories/TagRepository.php lines 15-80).
// Plain class instead of the Prettus BaseRepository (ADR 0024), as BrandRepository.
class TagRepository
{
    use MediaManager;

    /**
     * Legacy `$dataArray`: the only request keys that reach the model on update.
     */
    protected array $dataArray = [
        'name',
        'slug',
        'icon',
        'image',
    ];

    /**
     * @return Builder<Tag>
     */
    public function query(): Builder
    {
        return Tag::query();
    }

    public function findOrFail(int|string $id): Tag
    {
        return Tag::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Tag
    {
        /** @var Tag $tag */
        $tag = Tag::query()->create($data);

        return $tag;
    }

    public function updateTag(Request $request, Tag $tag): Tag
    {
        $data = $request->only($this->dataArray);
        if (isset($data['name'])) {
            $data['slug'] = $this->makeSlug($request, 'slug', $tag->id);
        }
        $tag->update($data);
        if ($request->has('products')) {
            $products = array_filter(array_map('intval', (array) $request->products), fn ($id) => $id > 0);
            $tag->products()->sync($products);
        }
        if ($request->has('image')) {
            if (! $this->updateSingleImage($request, 'image', $tag, 'tags', 'tags')) {
                throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
            }
        }
        if ($request->has('icon')) {
            if (! $this->updateSingleImage($request, 'icon', $tag, 'tags', 'tags')) {
                throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
            }
        }

        return $this->findOrFail($tag->id);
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
            return Slug::make(slugText: (string) $slugText, model: Tag::class, update: $update);
        }

        return Slug::make(slugText: (string) $slugText, model: Tag::class, key: $key, update: $update);
    }
}

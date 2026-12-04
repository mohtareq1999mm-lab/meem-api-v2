<?php

namespace Modules\Catalog\Repositories;

use App\Traits\MediaManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Category;
use Modules\Catalog\Support\Slug;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\CategoryRepository
// (legacy packages/marvel/src/Database/Repositories/CategoryRepository.php lines 17-124).
//
// Deviation S4 (docs/specs/catalog/tickets/K2-categories.md): the Prettus
// BaseRepository base class is not ported (ADR 0024).
// K6b restores the K2 S5 `products` sync (legacy lines 64-66 and 112-114).
class CategoryRepository
{
    use MediaManager;

    /**
     * Legacy `$dataArray`: the only request keys that reach the model.
     */
    protected array $dataArray = [
        'name',
        'slug',
        'details',
        'parent_id',
        'is_featured',
        'active_nav',
        'status',
    ];

    /**
     * @return Builder<Category>
     */
    public function query(): Builder
    {
        return Category::query();
    }

    public function findOrFail(int|string $id): Category
    {
        return Category::query()->findOrFail($id);
    }

    public function saveCategory(Request $request): Category
    {
        try {
            DB::beginTransaction();
            $request['slug'] = $this->makeSlug($request);
            $data = $request->only($this->dataArray);

            $category = Category::query()->create($data);

            if ($request->has('products')) {
                $category->products()->sync($request->products);
            }

            if ($request->has('image-desktop')) {
                if (! $this->uploadSingleImage($request, 'image-desktop', $category, 'categories-desktop', 'categories')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }
            if ($request->has('image-mobile')) {
                if (! $this->uploadSingleImage($request, 'image-mobile', $category, 'categories-mobile', 'categories')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }

            DB::commit();

            return $category;
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new HttpException(500, $e->getMessage());
        }
    }

    public function updateCategory(Request $request, Category $category): Category
    {
        try {
            DB::beginTransaction();

            $data = $request->only($this->dataArray);
            if (isset($data['name'])) {
                $data['slug'] = $this->makeSlug($request, 'slug', $category->id);
            }
            $category->update($data);

            if ($request->has('image-desktop')) {
                if (! $this->updateSingleImage($request, 'image-desktop', $category, 'categories-desktop', 'categories')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }
            if ($request->has('image-mobile')) {
                if (! $this->updateSingleImage($request, 'image-mobile', $category, 'categories-mobile', 'categories')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }
            if ($request->has('products')) {
                $category->products()->sync($request->products);
            }
            DB::commit();

            return $this->findOrFail($category->id);
        } catch (ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new HttpException(500, $e->getMessage());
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
            return Slug::make(slugText: (string) $slugText, model: Category::class, update: $update);
        }

        return Slug::make(slugText: (string) $slugText, model: Category::class, key: $key, update: $update);
    }
}

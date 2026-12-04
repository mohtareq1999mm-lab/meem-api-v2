<?php

namespace Modules\Catalog\Repositories;

use App\Traits\MediaManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Catalog\Models\Brand;
use Modules\Catalog\Support\Slug;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\BrandRepository
// (legacy packages/marvel/src/Database/Repositories/BrandRepository.php lines 14-125).
//
// Deviation S1 (docs/specs/catalog/tickets/K1-brands.md): the legacy repository
// extends the Prettus BaseRepository, which v2 does not ship (ADR 0024). The port is
// a plain class exposing the query builder plus the two inherited helpers the legacy
// repository actually used (create, findOrFail).
// K6b restores the K1 S2 `products` sync (legacy lines 58-61 and 92-95).
class BrandRepository
{
    use MediaManager;

    /**
     * Legacy `$dataArray`: the only request keys that reach the model.
     */
    protected array $dataArray = [
        'name',
        'slug',
        'details',
        'status',
    ];

    /**
     * @return Builder<Brand>
     */
    public function query(): Builder
    {
        return Brand::query();
    }

    public function findOrFail(int|string $id): Brand
    {
        return Brand::query()->findOrFail($id);
    }

    public function saveBrand(Request $request): Brand
    {
        try {
            DB::beginTransaction();
            $data = $request->only($this->dataArray);
            $data['slug'] = $this->makeSlug($request);

            $brand = Brand::query()->create($data);

            if ($request->has('products')) {
                $products = array_filter(array_map('intval', (array) $request->products), fn ($id) => $id > 0);
                $brand->products()->sync($products);
            }

            if ($request->has('image-desktop')) {
                if (! $this->uploadSingleImage($request, 'image-desktop', $brand, 'brands-desktop', 'brands')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }
            if ($request->has('image-mobile')) {
                if (! $this->uploadSingleImage($request, 'image-mobile', $brand, 'brands-mobile', 'brands')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }

            DB::commit();

            return $brand;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Brand save failed: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
            throw new HttpException(500, COULD_NOT_CREATE_THE_RESOURCE);
        }
    }

    public function updateBrand(Request $request, Brand $brand): Brand
    {
        try {
            DB::beginTransaction();
            $data = $request->only($this->dataArray);
            if (isset($data['name'])) {
                $data['slug'] = $this->makeSlug($request, 'slug', $brand->id);
            }
            $brand->update($data);
            if ($request->has('products')) {
                $products = array_filter(array_map('intval', (array) $request->products), fn ($id) => $id > 0);
                $brand->products()->sync($products);
            }

            if ($request->has('image-desktop')) {
                if (! $this->updateSingleImage($request, 'image-desktop', $brand, 'brands-desktop', 'brands')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }
            if ($request->has('image-mobile')) {
                if (! $this->updateSingleImage($request, 'image-mobile', $brand, 'brands-mobile', 'brands')) {
                    throw new HttpException(422, 'Logo upload failed, please check the file format or size.');
                }
            }
            DB::commit();

            return $this->findOrFail($brand->id);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Brand update failed: '.$e->getMessage(), ['trace' => $e->getTraceAsString()]);
            throw new HttpException(500, COULD_NOT_UPDATE_THE_RESOURCE);
        }
    }

    /**
     * @param  array<int, int|string>  $brands
     */
    public function reorder(array $brands): void
    {
        try {
            DB::beginTransaction();
            Brand::setNewOrder($brands);
            DB::commit();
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
            return Slug::make(slugText: (string) $slugText, model: Brand::class, update: $update);
        }

        return Slug::make(slugText: (string) $slugText, model: Brand::class, key: $key, update: $update);
    }
}

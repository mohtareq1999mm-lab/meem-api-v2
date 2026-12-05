<?php

namespace Modules\Catalog\Services;

use App\Services\General\ProductService;
use App\Traits\HasChannelFilter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Modules\Catalog\Models\Brand;

// Parity port of App\Services\General\BrandService
// (legacy app/Services/General/BrandService.php lines 8-49).
class BrandService
{
    use HasChannelFilter;

    public function getBrands(Request $request): Collection
    {
        $limit = min(100, max(1, (int) $request->get('limit', 10)));
        $start_date = $request->query('start_date');
        $end_date = $request->query('end_date');
        $brandsId = $request->query('brandsId');
        $order = $request->query('order', 'desc');

        $query = Brand::query()->active()
            ->when($start_date, function ($query) use ($start_date) {
                $query->where('created_at', '>=', $start_date);
            })
            ->when($end_date, function ($query) use ($end_date) {
                $query->where('created_at', '<=', $end_date);
            });

        if (! empty($brandsId)) {
            $ids = is_array($brandsId) ? $brandsId : explode(',', (string) $brandsId);
            $ids = array_filter($ids, 'is_numeric');
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }

        return $query->orderBy('id', $order)->limit($limit)->get();
    }

    public function getBrandBySlug(string $slug): ?Brand
    {
        $brand = Brand::query()->active()->search('slug', $slug, app()->getLocale())->first();
        if ($brand) {
            $brand->load(['products' => function ($q) {
                $q->active()->tap(fn ($qq) => $this->applyChannelHomeFilter($qq));
                $q->withAvg(app(ProductService::class)->approvedReviews(), 'rating');
            }]);
            app(ProductService::class)->enrichCollectionWithPricing($brand->products);
        }

        return $brand;
    }

    public function getBrandsProductsByQtySet(Request $request): \Illuminate\Support\Collection
    {
        $qty = min(100, max(1, (int) $request->query('limit', 10)));
        $qtyBrand = min(100, max(1, (int) $request->query('limit_brand', 10)));
        $start_date = $request->query('start_date', '');
        $end_date = $request->query('end_date', '');

        $brands = Brand::query()->active()
            ->when(! empty($start_date), function ($query) use ($start_date) {
                $query->where('created_at', '>=', $start_date);
            })
            ->when(! empty($end_date), function ($query) use ($end_date) {
                $query->where('created_at', '<=', $end_date);
            })
            ->with(['products' => function ($query) use ($qty) {
                $query->active()->tap(fn ($qq) => $this->applyChannelHomeFilter($qq));
                $query->with(['media'])->withAvg(app(ProductService::class)->approvedReviews(), 'rating')->limit($qty);
            }])
            ->limit($qtyBrand)
            ->get()
            ->pluck('products')
            ->flatten();

        return app(ProductService::class)->enrichCollectionWithPricing($brands);
    }
}

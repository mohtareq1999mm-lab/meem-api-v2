<?php

namespace Modules\Catalog\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Modules\Catalog\Models\Brand;

// Parity port of App\Services\General\BrandService
// (legacy app/Services/General/BrandService.php lines 8-49).
//
// Deviation S3 (docs/specs/catalog/tickets/K1-brands.md): getBrandBySlug no longer
// eager-loads products or enriches their pricing, and getBrandsProductsByQtySet is
// not ported at all, because both need the products module (K6).
class BrandService
{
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
        return Brand::query()->active()->search('slug', $slug, app()->getLocale())->first();
    }
}

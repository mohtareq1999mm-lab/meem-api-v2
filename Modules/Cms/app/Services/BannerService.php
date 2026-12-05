<?php

namespace Modules\Cms\Services;

use App\Services\General\ProductService;
use App\Traits\HasChannelFilter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Modules\Cms\Models\Banner;

// Parity port of App\Services\General\BannerService
// (legacy app/Services/General/BannerService.php lines 8-49).
class BannerService
{
    use HasChannelFilter;

    public function getBanners(Request $request): Collection
    {
        $limit = min(100, max(1, (int) $request->get('limit', 10)));
        $start_date = $request->query('start_date');
        $end_date = $request->query('end_date');
        $bannersId = $request->query('bannersId');
        $order = $request->query('order', 'desc');

        $query = Banner::active()
            ->when($start_date, function ($query) use ($start_date) {
                $query->where('created_at', '>=', $start_date);
            })
            ->when($end_date, function ($query) use ($end_date) {
                $query->where('created_at', '<=', $end_date);
            });

        if (! empty($bannersId)) {
            $ids = is_array($bannersId) ? $bannersId : explode(',', $bannersId);
            $ids = array_filter($ids, 'is_numeric');
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }

        return $query->orderBy('id', $order)->limit($limit)->get();
    }

    public function getBannerBySlug(string $slug, mixed $with_products = false): ?Banner
    {
        $banner = Banner::active()->search('slug', $slug, app()->getLocale())->first();
        if ($banner && $with_products !== 'false') {
            $banner->load(['products' => fn ($q) => $q->scopes(['active'])->tap(fn ($qq) => $this->applyChannelHomeFilter($qq))]);
            app(ProductService::class)->enrichCollectionWithPricing($banner->products);
        }

        return $banner;
    }
}

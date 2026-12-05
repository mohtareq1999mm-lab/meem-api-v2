<?php

namespace Modules\Marketing\Services;

use App\Services\General\ProductService;
use App\Traits\HasChannelFilter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Marketing\Models\Promotion;

// Parity port of App\Services\General\PromotionDataService
// (legacy app/Services/General/PromotionDataService.php all lines).
class PromotionDataService
{
    use HasChannelFilter;

    /**
     * @return LengthAwarePaginator<int, Promotion>
     */
    public function paginatePromotion(Request $request): LengthAwarePaginator
    {
        $limit = min(100, max(1, (int) $request->get('limit', 10)));
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $promotionsId = $request->query('promotionsId');
        $order = $request->query('order', 'desc');

        $query = Promotion::query()->valid()
            ->when($startDate, function ($query) use ($startDate) {
                $query->where('created_at', '>=', $startDate);
            })
            ->when($endDate, function ($query) use ($endDate) {
                $query->where('created_at', '<=', $endDate);
            });

        if (! empty($promotionsId)) {
            $ids = is_array($promotionsId) ? $promotionsId : explode(',', $promotionsId);
            $ids = array_filter($ids, 'is_numeric');
            if (! empty($ids)) {
                $query->whereIn('id', $ids);
            }
        }

        return $query->orderBy('id', $order)->paginate($limit);
    }

    public function getPromotionBySlug(string $slug): ?Promotion
    {
        // Legacy quirk kept: `search` is a LIKE '%slug%' match, first hit wins.
        $promotion = Promotion::valid()->search('slug', $slug, app()->getLocale())->first();
        if ($promotion) {
            $promotion->load(['products' => fn ($q) => $q->active()->tap(fn ($qq) => $this->applyChannelHomeFilter($qq))]);
            app(ProductService::class)->enrichCollectionWithPricing($promotion->products);
        }

        return $promotion;
    }
}

<?php

namespace Modules\Cms\Services;

use App\Services\General\ProductService;
use App\Traits\HasChannelFilter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Modules\Cms\Models\Slider;

// Parity port of App\Services\General\SliderService
// (legacy app/Services/General/SliderService.php lines 8-48).
// Quirk pinned: unlike banners, limit is NOT clamped here and the slug lookup is an exact match.
class SliderService
{
    use HasChannelFilter;

    public function getSliders(Request $request): Collection
    {
        $start_date = $request->query('start_date');
        $end_date = $request->query('end_date');
        $limit = $request->get('limit', 10);
        $slidersId = $request->query('slidersId');
        $order = $request->query('order', 'desc');

        $sliders = Slider::active()
            ->when($start_date, function ($query) use ($start_date) {
                $query->where('created_at', '>=', $start_date);
            })
            ->when($end_date, function ($query) use ($end_date) {
                $query->where('created_at', '<=', $end_date);
            });

        if (! empty($slidersId)) {
            $ids = is_array($slidersId) ? $slidersId : explode(',', $slidersId);
            $ids = array_filter($ids, 'is_numeric');
            if (! empty($ids)) {
                $sliders->whereIn('id', $ids);
            }
        }

        return $sliders->orderBy('id', $order)->limit($limit)->get();
    }

    public function getSliderBySlug(string $slug): ?Slider
    {
        $slider = Slider::active()->where('slug', $slug)->first();
        if ($slider) {
            $slider->load(['products' => fn ($q) => $q->scopes(['active'])->tap(fn ($qq) => $this->applyChannelHomeFilter($qq))]);
            app(ProductService::class)->enrichCollectionWithPricing($slider->products);
        }

        return $slider;
    }
}

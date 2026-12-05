<?php

namespace Modules\Cms\Repositories;

use App\Traits\MediaManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Cms\Models\Slider;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\SliderRepository
// (legacy packages/marvel/src/Database/Repositories/SliderRepository.php lines 12-117).
// Deviations S1 and S2: see docs/specs/cms/tickets/M2-sliders.md.
class SliderRepository
{
    use MediaManager;

    public function findOrFail(int|string $id): Slider
    {
        return Slider::query()->findOrFail($id);
    }

    public function getSliders(Request $request): LengthAwarePaginator
    {
        $limit = $request->per_page ?? $request->limit ?? 15;
        $active = filter_var($request->active, FILTER_VALIDATE_BOOLEAN);
        $order = $request->order;
        $sortedBy = $request->sortedBy ?? 'asc';

        $query = Slider::query()->when($active, fn ($q) => $q->active());

        if ($order && in_array($order, ['id', 'title', 'slug', 'order', 'status', 'created_at', 'updated_at'])) {
            $query = $query->orderBy($order, $sortedBy === 'desc' ? 'desc' : 'asc');
        } else {
            $query = $query->ordered();
        }

        return $query->paginate($limit);
    }

    public function createSlider(Request $request): Slider
    {
        try {
            DB::beginTransaction();
            $slider = Slider::query()->create($request->except('image_desktop', 'image_mobile', 'products'));
            if ($request->has('image_desktop')) {
                if (! $this->uploadSingleImage($request, 'image_desktop', $slider, 'sliders-desktop', 'sliders')) {
                    throw new HttpException(422, 'Slider image upload failed, please check the file format or size.');
                }
            }
            if ($request->has('image_mobile')) {
                if (! $this->uploadSingleImage($request, 'image_mobile', $slider, 'sliders-mobile', 'sliders')) {
                    throw new HttpException(422, 'Slider image upload failed, please check the file format or size.');
                }
            }

            if ($request->has('products')) {
                $slider->products()->sync($request->products);
            }

            DB::commit();

            return $slider;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new HttpException(500, $e->getMessage());
        }
    }

    public function updateSlider(Request $request, int|string $id): Slider
    {
        try {
            DB::beginTransaction();
            $slider = $this->findOrFail($id);
            $slider->update($request->except('image_desktop', 'image_mobile', 'products'));
            if ($request->has('image_desktop')) {
                if (! $this->updateSingleImage($request, 'image_desktop', $slider, 'sliders-desktop', 'sliders')) {
                    throw new HttpException(422, 'Slider image upload failed, please check the file format or size.');
                }
            }
            if ($request->has('image_mobile')) {
                if (! $this->updateSingleImage($request, 'image_mobile', $slider, 'sliders-mobile', 'sliders')) {
                    throw new HttpException(422, 'Slider image upload failed, please check the file format or size.');
                }
            }

            if ($request->has('products')) {
                $slider->products()->sync($request->products);
            }

            DB::commit();

            return $slider;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new HttpException(400, NOT_FOUND);
        }
    }

    public function changeStatus(int|string $id): Slider
    {
        try {
            $slider = $this->findOrFail($id);
            $slider->update(['status' => ! $slider->status]);

            return $slider;
        } catch (\Exception $e) {
            throw new HttpException(400, NOT_FOUND);
        }
    }

    /**
     * @param  array<int, int|string>  $sliders
     */
    public function reorder(array $sliders): void
    {
        try {
            Slider::setNewOrder($sliders);
        } catch (\Exception $e) {
            throw new HttpException(500, $e->getMessage());
        }
    }
}

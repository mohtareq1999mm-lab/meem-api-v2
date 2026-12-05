<?php

namespace Modules\Cms\Repositories;

use App\Traits\MediaManager;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Cms\Models\Banner;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\BannerRepository
// (legacy packages/marvel/src/Database/Repositories/BannerRepository.php lines 13-116).
//
// Deviation S1 (docs/specs/cms/tickets/M1-banners.md): the legacy repository extends the
// Prettus BaseRepository, which v2 does not ship (ADR 0024). The port is a plain class
// exposing the inherited helpers the legacy code used (create via Banner::create,
// findOrFail, and the model's static setNewOrder for reorder).
class BannerRepository
{
    use MediaManager;

    public function findOrFail(int|string $id): Banner
    {
        return Banner::query()->findOrFail($id);
    }

    public function getBanners(): LengthAwarePaginator
    {
        $limit = request()->limit ?? 15;
        $active = request()->active ?? false;
        $banners = Banner::with('products')->when($active, fn ($query) => $query->active())->ordered()->paginate($limit);

        return $banners;
    }

    public function createBanner(Request $request): Banner
    {
        try {
            DB::beginTransaction();
            $banner = Banner::query()->create($request->except('image_desktop', 'image_mobile'));
            if ($request->has('products')) {
                $banner->products()->sync($request->products);
            }
            if ($request->has('image_desktop') || $request->has('image_mobile')) {
                if ($request->has('image_desktop')) {
                    if (! $this->uploadSingleImage($request, 'image_desktop', $banner, 'banners-desktop', 'banners')) {
                        throw new HttpException(422, 'Banner image upload failed, please check the file format or size.');
                    }
                }
                if ($request->has('image_mobile')) {
                    if (! $this->uploadSingleImage($request, 'image_mobile', $banner, 'banners-mobile', 'banners')) {
                        throw new HttpException(422, 'Banner image upload failed, please check the file format or size.');
                    }
                }
            }
            DB::commit();

            return $banner;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new HttpException(500, $e->getMessage());
        }
    }

    public function updateBanner(Request $request, int|string $id): Banner
    {
        try {
            DB::beginTransaction();
            $banner = $this->findOrFail($id);
            $banner->update($request->except('image_desktop', 'image_mobile'));
            if ($request->has('products')) {
                $banner->products()->sync($request->products);
            }
            if ($request->has('image_desktop')) {
                if (! $this->updateSingleImage($request, 'image_desktop', $banner, 'banners-desktop', 'banners')) {
                    throw new HttpException(422, 'Banner image upload failed, please check the file format or size.');
                }
            }
            if ($request->has('image_mobile')) {
                if (! $this->updateSingleImage($request, 'image_mobile', $banner, 'banners-mobile', 'banners')) {
                    throw new HttpException(422, 'Banner image upload failed, please check the file format or size.');
                }
            }
            DB::commit();

            return $banner;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new HttpException(400, NOT_FOUND);
        }
    }

    public function changeStatus(int|string $id): ?Banner
    {
        try {
            $banner = Banner::query()->find($id);
            // S2: null guard for static analysis. Legacy called ->update() on the
            // nullable find() result; unreachable in practice because the controller
            // validates exists:banners,id first. Reachable behavior is unchanged.
            if (! $banner) {
                throw new HttpException(400, NOT_FOUND);
            }
            $banner->update(['status' => ! $banner->status]);

            return $banner;
        } catch (\Exception $e) {
            throw new HttpException(400, NOT_FOUND);
        }
    }

    /**
     * @param  array<int, int|string>  $banners
     */
    public function reorder(array $banners): void
    {
        try {
            Banner::setNewOrder($banners);
        } catch (\Exception $e) {
            throw new HttpException(500, $e->getMessage());
        }
    }
}

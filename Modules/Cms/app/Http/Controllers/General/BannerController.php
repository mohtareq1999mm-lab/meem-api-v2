<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Resources\General\BannerResource;
use Modules\Cms\Services\BannerService;

// Parity port of App\Http\Controllers\Api\General\BannerController
// (legacy app/Http/Controllers/Api/General/BannerController.php lines 12-46).
class BannerController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly BannerService $bannerService) {}

    public function index(Request $request): JsonResponse
    {
        if ($slug = $request->query('slug')) {
            return $this->getBannerBySlug($slug, $request);
        }
        $banners = $this->bannerService->getBanners($request);
        $bannerCache = $this->remember(FrontendResource::BANNERS->value, md5($request->fullUrl()), $banners);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, BannerResource::collection($bannerCache));
    }

    public function getBannerBySlug(string $slug, Request $request): JsonResponse
    {
        $with_products = $request->query('with_products', false);
        $banner = $this->bannerService->getBannerBySlug($slug, $with_products);
        if (! $banner) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, BannerResource::make($banner));
    }
}

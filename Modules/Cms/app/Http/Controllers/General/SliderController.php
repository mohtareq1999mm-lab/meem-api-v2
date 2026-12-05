<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Resources\General\SliderResource;
use Modules\Cms\Services\SliderService;

// Parity port of App\Http\Controllers\Api\General\SliderController
// (legacy app/Http/Controllers/Api/General/SliderController.php lines 13-41).
class SliderController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly SliderService $sliderService) {}

    public function index(Request $request): JsonResponse
    {
        if ($slug = $request->query('slug')) {
            return $this->getSliderBySlug($slug);
        }
        $sliders = $this->sliderService->getSliders($request);
        $slidersCache = $this->remember(FrontendResource::SLIDERS->value, md5($request->fullUrl()), $sliders);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SliderResource::collection($slidersCache));
    }

    public function getSliderBySlug(string $slug): JsonResponse
    {
        $slider = $this->sliderService->getSliderBySlug($slug);
        if (! $slider) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, SliderResource::make($slider));
    }
}

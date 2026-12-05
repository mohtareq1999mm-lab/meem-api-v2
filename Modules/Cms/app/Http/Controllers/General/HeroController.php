<?php

namespace Modules\Cms\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Cms\Http\Resources\General\HeroResource;
use Modules\Cms\Services\HeroService;

// Parity port of App\Http\Controllers\Api\General\HeroController
// (legacy app/Http/Controllers/Api/General/HeroController.php lines 13-35).
class HeroController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly HeroService $heroService) {}

    public function index(Request $request): JsonResponse
    {
        $cacheKey = md5($request->fullUrl().'|'.app()->getLocale());
        $payload = $this->remember(FrontendResource::HERO->value, $cacheKey, function () use ($request) {
            $hero = $this->heroService->getActiveHero();
            if (! $hero) {
                return null;
            }

            return HeroResource::make($hero)->toArray($request);
        });

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $payload);
    }
}

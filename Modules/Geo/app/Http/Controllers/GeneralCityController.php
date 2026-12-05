<?php

namespace Modules\Geo\Http\Controllers;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Geo\Http\Resources\CityResource;
use Modules\Geo\Repositories\CityRepository;

// Parity port of App\Http\Controllers\Api\General\CityController
// (legacy app/Http/Controllers/Api/General/CityController.php lines 1-43).
//
// Storefront reads: legacy routes/api.php lines 121-122, inside the `v1/general`
// group (api + throttle:public-api, no auth).
class GeneralCityController extends CoreController
{
    use ApiResponse;
    use HasCache;

    public function __construct(private readonly CityRepository $cityRepository) {}

    public function index(): JsonResponse
    {
        // Lazy closure: the all() query must run only on cache miss.
        // The cities schema has no status column, so the active filter used by
        // governorates and countries does not apply here (legacy note kept).
        $cities = $this->remember(
            FrontendResource::CITIES->value,
            md5(request()->fullUrl()),
            fn () => $this->cityRepository->all()
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CityResource::collection($cities));
    }

    public function show(int $id): JsonResponse
    {
        $city = $this->cityRepository->findById($id, ['governorate']);

        if (! $city) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CityResource::make($city));
    }
}

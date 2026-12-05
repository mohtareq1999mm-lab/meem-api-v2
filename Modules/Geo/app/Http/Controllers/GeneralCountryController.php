<?php

namespace Modules\Geo\Http\Controllers;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Geo\Http\Resources\CountryResource;
use Modules\Geo\Repositories\CountryRepository;

// Parity port of App\Http\Controllers\Api\General\CountryController
// (legacy app/Http/Controllers/Api/General/CountryController.php lines 1-41).
//
// Storefront reads: legacy routes/api.php lines 117-118, inside the `v1/general`
// group (api + throttle:public-api, no auth). The admin CRUD stays on
// Modules\Geo\Http\Controllers\CountryController.
class GeneralCountryController extends CoreController
{
    use ApiResponse;
    use HasCache;

    public function __construct(private readonly CountryRepository $countryRepository) {}

    public function index(): JsonResponse
    {
        // Lazy closure: the allActive() query must run only on cache miss.
        $countries = $this->remember(
            FrontendResource::COUNTRIES->value,
            md5(request()->fullUrl()),
            fn () => $this->countryRepository->allActive()
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CountryResource::collection($countries));
    }

    public function show(int $id): JsonResponse
    {
        $country = $this->countryRepository->findById($id, ['governorates']);

        if (! $country || ! $country->status) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CountryResource::make($country));
    }
}

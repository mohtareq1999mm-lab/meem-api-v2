<?php

namespace Modules\Geo\Http\Controllers;

use App\Enums\FrontendResource;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Modules\Geo\Http\Resources\GovernorateResource;
use Modules\Geo\Repositories\GovernorateRepository;

// Parity port of App\Http\Controllers\Api\General\GovernorateController
// (legacy app/Http/Controllers/Api/General/GovernorateController.php lines 1-41).
//
// Storefront reads: legacy routes/api.php lines 115-116, inside the `v1/general`
// group (api + throttle:public-api, no auth).
class GeneralGovernorateController extends CoreController
{
    use ApiResponse;
    use HasCache;

    public function __construct(private readonly GovernorateRepository $governorateRepository) {}

    public function index(): JsonResponse
    {
        // Lazy closure: the allActive() query must run only on cache miss.
        $governorates = $this->remember(
            FrontendResource::GOVERNORATES->value,
            md5(request()->fullUrl()),
            fn () => $this->governorateRepository->allActive()
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, GovernorateResource::collection($governorates));
    }

    public function show(int $id): JsonResponse
    {
        $governorate = $this->governorateRepository->findById($id, ['country', 'shippingPrice']);

        if (! $governorate || ! $governorate->status) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, GovernorateResource::make($governorate));
    }
}

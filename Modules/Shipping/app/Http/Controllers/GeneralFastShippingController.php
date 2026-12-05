<?php

namespace Modules\Shipping\Http\Controllers;

use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Modules\Shipping\Repositories\FastShippingRepository;

// Parity port of App\Http\Controllers\Api\General\FastShippingController::status
// (legacy app/Http/Controllers/Api/General/FastShippingController.php lines 25-30).
//
// The route is the public storefront availability probe, legacy routes/api.php line
// 127, inside the `v1/general` group (api + throttle:public-api, no auth).
//
// Structural note: legacy reaches the repository through FastShippingService::getStatus(),
// which is a one-line delegate. v2 has no service facade for fast shipping (the admin
// settings controller reads FastShippingRepository directly, S1/ADR 0038), so this
// controller does the same. The payload is the repository's, unchanged.
class GeneralFastShippingController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly FastShippingRepository $repository) {}

    public function status(): JsonResponse
    {
        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, $this->repository->getStatus());
    }
}

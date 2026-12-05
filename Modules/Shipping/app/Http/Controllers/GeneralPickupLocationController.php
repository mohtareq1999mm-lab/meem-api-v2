<?php

namespace Modules\Shipping\Http\Controllers;

use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shipping\Http\Resources\General\PickupLocationResource;
use Modules\Shipping\Services\PickupLocationService;

// Parity port of App\Http\Controllers\Api\General\PickupLocationController
// (legacy app/Http/Controllers/Api/General/PickupLocationController.php, all lines).
class GeneralPickupLocationController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly PickupLocationService $pickupLocationService) {}

    public function index(Request $request): JsonResponse
    {
        $pickupLocations = $this->pickupLocationService->getPickupLocations($request);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, PickupLocationResource::collection($pickupLocations));
    }

    public function show(string $id): JsonResponse
    {
        try {
            $pickupLocation = $this->pickupLocationService->getPickupLocationById($id);
        } catch (ModelNotFoundException) {
            // Missing or inactive location: this endpoint's 404 contract.
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, PickupLocationResource::make($pickupLocation));
    }
}

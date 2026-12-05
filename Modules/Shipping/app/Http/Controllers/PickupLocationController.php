<?php

namespace Modules\Shipping\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shipping\Http\Requests\StorePickupLocationRequest;
use Modules\Shipping\Http\Requests\UpdatePickupLocationRequest;
use Modules\Shipping\Http\Resources\PickupLocationResource;
use Modules\Shipping\Models\PickupLocation;

// Parity port of Marvel\Http\Controllers\PickupLocationController
// (legacy packages/marvel/src/Http/Controllers/PickupLocationController.php, all lines).
// The Prettus repository is replaced by direct model queries (ADR 0024).
class PickupLocationController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct()
    {
        $this->middleware('permission:'.Permission::VIEW_PICKUP_LOCATIONS, ['only' => ['index']]);
        $this->middleware('permission:'.Permission::VIEW_PICKUP_LOCATIONS, ['only' => ['show']]);
        $this->middleware('permission:'.Permission::CREATE_PICKUP_LOCATION, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_PICKUP_LOCATION, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_PICKUP_LOCATION, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $limit = $request->per_page ?? $request->limit ?? 15;
        $search = $request->search ?? null;
        $active = $request->active ?? null;
        $inactive = $request->inactive ?? null;

        $query = PickupLocation::query()->orderBy('display_order')->orderBy('id');

        if ($active === 'true' || $active === '1') {
            $query = $query->active();
        }
        if ($inactive === 'true' || $inactive === '1') {
            $query = $query->inactive();
        }
        if ($search) {
            $query = $query->where('store_name', 'like', "%{$search}%");
        }

        $pickupLocations = $query->paginate($limit);
        $data = PickupLocationResource::collection($pickupLocations)->response()->getData(true);
        $dataCache = $this->remember(FrontendResource::PICKUP_LOCATIONS->value, md5($request->fullUrl()), $data);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $dataCache['data'] ?? [],
            'page' => $dataCache['meta']['current_page'] ?? 0,
            'current_page' => $dataCache['meta']['current_page'] ?? 0,
            'from' => $dataCache['meta']['from'] ?? 0,
            'to' => $dataCache['meta']['to'] ?? 0,
            'last_page' => $dataCache['meta']['last_page'] ?? 0,
            'path' => $dataCache['meta']['path'] ?? '',
            'per_page' => $dataCache['meta']['per_page'] ?? 0,
            'total' => $dataCache['meta']['total'] ?? 0,
            'next_page_url' => $dataCache['links']['next'] ?? '',
            'prev_page_url' => $dataCache['links']['prev'] ?? '',
            'last_page_url' => $dataCache['links']['last'] ?? '',
            'first_page_url' => $dataCache['links']['first'] ?? '',
        ]);
    }

    public function store(StorePickupLocationRequest $request): JsonResponse
    {
        try {
            $pickupLocation = PickupLocation::query()->create($request->validated());
            $this->flushTag(FrontendResource::PICKUP_LOCATIONS->value);

            return $this->apiResponse(PICKUP_LOCATION_CREATED_SUCCESSFULLY, 200, true, PickupLocationResource::make($pickupLocation));
        } catch (Exception $e) {
            throw new MarvelException(COULD_NOT_CREATE_THE_RESOURCE);
        }
    }

    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $pickupLocation = PickupLocation::query()->findOrFail($id);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, PickupLocationResource::make($pickupLocation));
        } catch (Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function update(UpdatePickupLocationRequest $request, string $id): JsonResponse
    {
        try {
            $pickupLocation = PickupLocation::query()->findOrFail($id);
            $pickupLocation->update($request->validated());
            $this->flushTag(FrontendResource::PICKUP_LOCATIONS->value);

            return $this->apiResponse(PICKUP_LOCATION_UPDATED_SUCCESSFULLY, 200, true, PickupLocationResource::make($pickupLocation));
        } catch (Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            PickupLocation::query()->findOrFail($id)->delete();
            $this->flushTag(FrontendResource::PICKUP_LOCATIONS->value);

            return $this->apiResponse(PICKUP_LOCATION_DELETED_SUCCESSFULLY, 200, true);
        } catch (Exception $e) {
            throw new MarvelException(NOT_FOUND);
        }
    }
}

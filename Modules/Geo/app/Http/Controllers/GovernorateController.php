<?php

namespace Modules\Geo\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission as PermissionEnum;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Geo\Http\Requests\GovernorateStoreRequest;
use Modules\Geo\Http\Requests\GovernorateUpdateRequest;
use Modules\Geo\Http\Resources\GovernorateResource;
use Modules\Geo\Repositories\GovernorateRepository;
use Modules\Shipping\Http\Requests\BulkStatusRequest;

// Parity port of Marvel\Http\Controllers\GovernorateController
// (legacy packages/marvel/src/Http/Controllers/GovernorateController.php lines 1-160).
class GovernorateController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly GovernorateRepository $repository)
    {
        $this->middleware('permission:'.PermissionEnum::VIEW_GOVERNORATE, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.PermissionEnum::CREATE_GOVERNORATE, ['only' => ['store']]);
        $this->middleware('permission:'.PermissionEnum::UPDATE_GOVERNORATE, ['only' => ['update']]);
        $this->middleware('permission:'.PermissionEnum::DELETE_GOVERNORATE, ['only' => ['destroy']]);
    }

    public function index(Request $request): JsonResponse
    {
        $governorates = $this->repository->paginate(
            (int) $request->get('limit', 15),
            $request->get('search'),
            $request->has('status') ? (bool) $request->get('status') : null,
            $request->get('country_id') ? (int) $request->get('country_id') : null
        );
        $governoratesCache = $this->remember(FrontendResource::GOVERNORATES->value, md5($request->fullUrl()), $governorates);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, GovernorateResource::collection($governoratesCache));
    }

    public function store(GovernorateStoreRequest $request): JsonResponse
    {
        $governorate = $this->repository->create($request->validated());
        $this->flushTag(FrontendResource::GOVERNORATES->value);

        return $this->apiResponse(GOVERNORATE_CREATED_SUCCESSFULLY, 201, true, GovernorateResource::make($governorate));
    }

    public function show(int $id): JsonResponse
    {
        $governorate = $this->repository->findById($id, ['country', 'cities', 'shippingPrice']);
        if (! $governorate) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, GovernorateResource::make($governorate));
    }

    public function update(GovernorateUpdateRequest $request, int $id): JsonResponse
    {
        $governorate = $this->repository->findById($id);
        if (! $governorate) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
        $governorate = $this->repository->update($governorate, $request->validated());
        $this->flushTag(FrontendResource::GOVERNORATES->value);

        return $this->apiResponse(GOVERNORATE_UPDATED_SUCCESSFULLY, 200, true, GovernorateResource::make($governorate));
    }

    public function destroy(int $id): JsonResponse
    {
        $governorate = $this->repository->findById($id);
        if (! $governorate) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
        $this->repository->delete($governorate);
        $this->flushTag(FrontendResource::GOVERNORATES->value);

        return $this->apiResponse(GOVERNORATE_DELETED_SUCCESSFULLY, 200, true);
    }

    public function cities(int $governorate): JsonResponse
    {
        $governorateModel = $this->repository->findById($governorate, ['cities']);
        if (! $governorateModel) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, GovernorateResource::make($governorateModel));
    }

    public function shippingPrice(int $governorate): JsonResponse
    {
        $governorateModel = $this->repository->findById($governorate, ['shippingPrice']);
        if (! $governorateModel) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, GovernorateResource::make($governorateModel));
    }

    public function bulkStatus(BulkStatusRequest $request): JsonResponse
    {
        $count = $this->repository->bulkStatus($request->input('ids', []), (bool) $request->input('status'));
        $this->flushTag(FrontendResource::GOVERNORATES->value);

        return $this->apiResponse(BULK_STATUS_UPDATED_SUCCESSFULLY, 200, true);
    }

    public function toggleFastShipping(Request $request, int $id): JsonResponse
    {
        $governorate = $this->repository->findById($id);
        if (! $governorate) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
        $validated = $request->validate([
            'is_fast_shipping_enabled' => ['required', 'boolean'],
        ]);
        $governorate = $this->repository->update($governorate, $validated);
        $this->flushTag(FrontendResource::GOVERNORATES->value);

        return $this->apiResponse(GOVERNORATE_UPDATED_SUCCESSFULLY, 200, true, GovernorateResource::make($governorate));
    }
}

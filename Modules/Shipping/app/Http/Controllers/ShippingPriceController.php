<?php

namespace Modules\Shipping\Http\Controllers;

use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Shipping\Http\Requests\BulkStatusRequest;
use Modules\Shipping\Http\Requests\ShippingPriceStoreRequest;
use Modules\Shipping\Http\Requests\ShippingPriceUpdateRequest;
use Modules\Shipping\Http\Resources\ShippingPriceResource;
use Modules\Shipping\Repositories\ShippingPriceRepository;

// Parity port of Marvel\Http\Controllers\ShippingPriceController
// (legacy packages/marvel/src/Http/Controllers/ShippingPriceController.php lines 1-137).
// The OpenApi annotations are dropped: v2 does not install zircote/swagger-php.
//
// Permission gating lives on the legacy route (`apiResource(...)->middleware(
// 'permission:manage-shipping-prices')`), so it covers index and show as well.
// The constructor below repeats it for the write methods, exactly as legacy does.
class ShippingPriceController extends CoreController
{
    use ApiResponse;

    public function __construct(private readonly ShippingPriceRepository $repository)
    {
        $this->middleware('permission:'.Permission::MANAGE_SHIPPING_PRICES, ['only' => ['store', 'update', 'destroy', 'bulkStatus']]);
    }

    public function index(Request $request): JsonResponse
    {
        $prices = $this->repository->paginate(
            (int) $request->get('per_page', 15),
            $request->has('status') ? (bool) $request->get('status') : null,
            $request->get('governorate_id') ? (int) $request->get('governorate_id') : null
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ShippingPriceResource::collection($prices));
    }

    public function store(ShippingPriceStoreRequest $request): JsonResponse
    {
        $price = $this->repository->create($request->validated());

        return $this->apiResponse(CREATE_DATA_SUCCESSFULLY, 201, true, ShippingPriceResource::make($price));
    }

    public function show(int $id): JsonResponse
    {
        $price = $this->repository->findById($id, ['governorate']);

        if (! $price) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, ShippingPriceResource::make($price));
    }

    public function update(ShippingPriceUpdateRequest $request, int $id): JsonResponse
    {
        $price = $this->repository->findById($id);

        if (! $price) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        $price = $this->repository->update($price, $request->validated());

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, ShippingPriceResource::make($price));
    }

    public function destroy(int $id): JsonResponse
    {
        $price = $this->repository->findById($id);

        if (! $price) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }

        $this->repository->delete($price);

        return $this->apiResponse(DELETE_DATA_SUCCESSFULLY, 200, true);
    }

    public function bulkStatus(BulkStatusRequest $request): JsonResponse
    {
        $count = $this->repository->bulkStatus($request->input('ids', []), (bool) $request->input('status'));

        return $this->apiResponse(UPDATE_DATA_SUCCESSFULLY, 200, true, ['updated' => $count]);
    }
}

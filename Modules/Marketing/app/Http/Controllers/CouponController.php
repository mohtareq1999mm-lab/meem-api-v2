<?php

namespace Modules\Marketing\Http\Controllers;

use App\Enums\FrontendResource;
use App\Enums\Permission;
use App\Exceptions\MarvelException;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Marketing\Http\Requests\CouponIndexRequest;
use Modules\Marketing\Http\Requests\CouponRequest;
use Modules\Marketing\Http\Requests\UpdateCouponRequest;
use Modules\Marketing\Http\Resources\CouponResource;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Repositories\CouponRepository;
use Modules\Marketing\Services\Coupon\Discovery\AdminCouponFilter;
use Throwable;

// Parity port of Marvel\Http\Controllers\CouponController (admin CRUD)
// (legacy packages/marvel/src/Http/Controllers/CouponController.php lines 1-170).
// approveCoupon/disApproveCoupon/addCouponToCart have no legacy route and are not ported.
// The storefront claim action is ported with the storefront coupon controller (B2c).
class CouponController extends CoreController
{
    use ApiResponse, HasCache;

    public function __construct(private readonly CouponRepository $repository)
    {
        $this->middleware('permission:'.Permission::VIEW_COUPONS, ['only' => ['index', 'show']]);
        $this->middleware('permission:'.Permission::CREATE_COUPON, ['only' => ['store']]);
        $this->middleware('permission:'.Permission::UPDATE_COUPON, ['only' => ['update']]);
        $this->middleware('permission:'.Permission::DELETE_COUPON, ['only' => ['destroy']]);
    }

    public function index(CouponIndexRequest $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 15);
        $query = $this->fetchCoupons($request);
        $coupons = $query->with(['assignments:id,coupon_id,user_id,max_uses,used,expires_at,assigned_at', 'targeting'])->paginate($limit)->withQueryString();
        $couponData = CouponResource::collection($coupons)->response()->getData(true);
        $couponCache = $this->remember(FrontendResource::COUPONS->value, md5($request->fullUrl()), $couponData);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $couponCache['data'] ?? [],
            'page' => $couponCache['meta']['current_page'] ?? 0,
            'current_page' => $couponCache['meta']['current_page'] ?? 0,
            'from' => $couponCache['meta']['from'] ?? 0,
            'to' => $couponCache['meta']['to'] ?? 0,
            'last_page' => $couponCache['meta']['last_page'] ?? 0,
            'path' => $couponCache['meta']['path'] ?? '',
            'per_page' => $couponCache['meta']['per_page'] ?? 0,
            'total' => $couponCache['meta']['total'] ?? 0,
            'next_page_url' => $couponCache['links']['next'] ?? '',
            'prev_page_url' => $couponCache['links']['prev'] ?? '',
            'last_page_url' => $couponCache['links']['last'] ?? '',
            'first_page_url' => $couponCache['links']['first'] ?? '',
        ]);
    }

    /**
     * @return Builder<Coupon>
     */
    public function fetchCoupons(Request $request): Builder
    {
        $active = $request->active ?? null;
        $inactive = $request->inactive ?? null;
        $search = $request->search ?? null;
        $order = $request->order;
        $sortedBy = $request->sortedBy ?? 'asc';
        $query = $this->repository->modelQuery();
        if ($active) {
            $query = $query->valid();
        }
        if ($inactive) {
            $query = $query->where(fn ($q) => $q->invalid());
        }
        if ($search) {
            $query = $query->where(function ($q) use ($search) {
                $q->search('name', $search, app()->getLocale())
                    ->orWhere('code', 'like', "%$search%");
            });
        }
        $query = AdminCouponFilter::apply($query, $request);
        if ($order && in_array($order, ['id', 'code', 'name', 'discount', 'discount_type', 'start_date', 'end_date', 'limiter', 'used', 'status', 'created_at', 'updated_at'])) {
            $query = $query->orderBy($order, $sortedBy === 'desc' ? 'desc' : 'asc');
        }

        return $query;
    }

    public function store(CouponRequest $request): JsonResponse
    {
        try {
            $coupon = $this->repository->storeCoupon($request);
            $this->flushTag(FrontendResource::COUPONS->value);

            return $this->apiResponse(CREATED_COUPON_SUCCESSFULLY, 201, true, CouponResource::make($coupon));
        } catch (MarvelException $e) {
            return $this->apiResponse(COULD_NOT_CREATE_THE_RESOURCE, 400, false);
        }
    }

    public function show(Request $request, string $id): JsonResponse
    {
        try {
            $coupon = $this->repository->modelQuery()->where('id', $id)->orWhere('code', $id)->firstOrFail();
            $coupon->loadMissing(['assignments:id,coupon_id,user_id,max_uses,used,expires_at,assigned_at', 'targeting']);

            return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CouponResource::make($coupon));
        } catch (Throwable $e) {
            return $this->apiResponse(NOT_FOUND, 404, false);
        }
    }

    public function update(UpdateCouponRequest $request, string $id): JsonResponse
    {
        try {
            $coupon = $this->repository->updateCoupon($id, $request);
            $this->flushTag(FrontendResource::COUPONS->value);

            return $this->apiResponse(UPDATED_COUPON_SUCCESSFULLY, 200, true, CouponResource::make($coupon));
        } catch (MarvelException $th) {
            return $this->apiResponse(COULD_NOT_UPDATE_THE_RESOURCE, 400, false);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        $this->repository->findOrFail($id)->delete();
        $this->flushTag(FrontendResource::COUPONS->value);

        return $this->apiResponse(DELETED_COUPON_SUCCESSFULLY, 200, true);
    }
}

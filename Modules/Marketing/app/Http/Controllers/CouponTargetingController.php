<?php

namespace Modules\Marketing\Http\Controllers;

use App\Enums\Permission;
use App\Http\Controllers\CoreController;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Marketing\Events\Coupons\CouponTargetingChanged;
use Modules\Marketing\Http\Controllers\Concerns\AuthorizesCouponAdmin;
use Modules\Marketing\Http\Requests\UpsertTargetingRequest;
use Modules\Marketing\Http\Resources\Coupon\CouponTargetingResource;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponTargeting;
use Modules\Marketing\Services\Coupon\Discovery\CouponDiscoveryCache;
use Modules\Marketing\Services\Coupon\RuleTreeValidator;

// Parity port of legacy app/Http/Controllers/Api/Admin/CouponTargetingController.php (all lines).
class CouponTargetingController extends CoreController
{
    use ApiResponse, AuthorizesCouponAdmin;

    public function __construct()
    {
        $this->middleware('permission:'.Permission::COUPONS_TARGETING_SHOW, ['only' => ['show']]);
        $this->middleware('permission:'.Permission::COUPONS_TARGETING_UPDATE, ['only' => ['upsert']]);
        $this->middleware('permission:'.Permission::COUPONS_TARGETING_DELETE, ['only' => ['destroy']]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->authorizeCouponRead($request);
        $coupon = Coupon::findOrFail($id);
        $targeting = $coupon->targeting;

        if (! $targeting) {
            return $this->apiResponse(COUPON_NO_TARGETING, 404, false);
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CouponTargetingResource::make($targeting));
    }

    public function upsert(UpsertTargetingRequest $request, int $id): JsonResponse
    {
        $this->authorizeCouponWrite($request);
        $coupon = Coupon::findOrFail($id);
        $data = $request->validated();

        // Fail-closed rule_tree validation (admin input never creates an open gate).
        $check = RuleTreeValidator::validate($data['rule_tree'] ?? null);
        if (! $check['valid']) {
            return $this->apiResponse(COULD_NOT_UPDATE_THE_RESOURCE, 422, false, [
                'errors' => $check['errors'],
            ]);
        }

        $targeting = DB::transaction(function () use ($coupon, $data) {
            return CouponTargeting::updateOrCreate(
                ['coupon_id' => $coupon->getKey()],
                [
                    'mode' => $data['mode'],
                    'require_claim' => (bool) $data['require_claim'],
                    'max_claims' => $data['max_claims'] ?? null,
                    'claim_ttl_hours' => $data['claim_ttl_hours'] ?? null,
                    'rule_tree' => $data['rule_tree'] ?? null,
                ]
            );
        });

        // A new targeting version re-opens distribution evaluation.
        event(new CouponTargetingChanged($coupon->fresh() ?? $coupon));

        CouponDiscoveryCache::invalidate();

        return $this->apiResponse(UPDATED_COUPON_SUCCESSFULLY, 200, true, CouponTargetingResource::make($targeting->fresh()));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->authorizeCouponWrite($request);
        $coupon = Coupon::findOrFail($id);
        $targeting = $coupon->targeting;

        if (! $targeting) {
            return $this->apiResponse(COUPON_NO_TARGETING, 404, false);
        }

        $targeting->delete();

        event(new CouponTargetingChanged($coupon->fresh() ?? $coupon));

        CouponDiscoveryCache::invalidate();

        return $this->apiResponse(DELETED_COUPON_SUCCESSFULLY, 200, true);
    }
}

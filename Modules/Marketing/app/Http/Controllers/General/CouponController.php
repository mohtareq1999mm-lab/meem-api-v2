<?php

namespace Modules\Marketing\Http\Controllers\General;

use App\Enums\FrontendResource;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use App\Traits\HasCache;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Marketing\Exceptions\CouponClaimException;
use Modules\Marketing\Http\Requests\ClaimCouponRequest;
use Modules\Marketing\Http\Resources\CouponClaimResource;
use Modules\Marketing\Http\Resources\CustomerCouponResource;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Models\CouponAssignment;
use Modules\Marketing\Models\CouponClaim;
use Modules\Marketing\Services\Coupon\CouponClaimService;
use Modules\Marketing\Services\Coupon\Discovery\CouponDiscoveryCache;
use Modules\Marketing\Services\Coupon\Distribution\Discovery\AvailableCouponsService;
use Modules\Marketing\Services\CouponService;

class CouponController extends Controller
{
    use ApiResponse, HasCache;

    protected $couponService;

    public function __construct(CouponService $couponService)
    {
        $this->couponService = $couponService;
    }

    public function index(Request $request)
    {
        // Customer discovery: the response carries per-customer eligibility,
        // so authenticated responses must never share the anonymous cache
        // entry (short per-user TTL mirrors the discovery service).
        $user = $request->user();

        if ($user === null && $request->bearerToken() !== null) {
            // A credential was presented but resolves to nobody (expired,
            // revoked, or malformed token). Serve 401 instead of silently
            // degrading to the guest shape: the documented client flow
            // clears the dead token and re-authenticates on 401, which is
            // the only way the customer can receive their codes. The token
            // itself is never logged. Guests without any header are
            // unaffected and keep the public listing below.
            Log::info('coupon.discovery.unresolvable_bearer_token', [
                'path' => $request->path(),
            ]);

            return $this->apiResponse(__('message.ERROR.UNAUTHENTICATED'), 401, false);
        }
        $coupons = $this->couponService->getCoupons($request, $user);

        // Versioned keys: CouponDiscoveryCache::invalidate() retires every
        // listing variant after coupon/targeting/assignment/claim/usage
        // writes (see the helper for the mutation matrix).
        $version = CouponDiscoveryCache::version();

        if ($user) {
            $couponsCache = $this->remember(
                FrontendResource::COUPONS->value,
                md5($request->fullUrl().':user:'.$user->getKey().':v'.$version),
                $coupons,
                now()->addMinute(),
            );
        } else {
            $couponsCache = $this->remember(
                FrontendResource::COUPONS->value,
                md5($request->fullUrl().':v'.$version),
                $coupons
            );
        }

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, CustomerCouponResource::collection($couponsCache));
    }

    public function applyCoupon(Request $request)
    {
        $request->validate([
            'code' => ['required', 'string', 'max:191'],
        ]);

        // AREA_IN saved-address remediation: coupon area eligibility is
        // derived from the authenticated user's saved addresses. No
        // customer-supplied governorate is accepted or needed here.
        $code = $request->get('code');
        $result = $this->couponService->addCouponToCart($code);

        if ($result === null) {
            return $this->apiResponse(INVALID_COUPON_CODE_OR_COUPON_CANNOT_BE_APPLIED_OR_COUPON_USAGE_LIMIT_REACHED, 400, false, ['reason' => 'no_cart', 'code' => 'COUPON_NO_CART']);
        }

        // P2-4: machine-readable rejection code; envelope unchanged.
        if (isset($result['invalid']) && $result['invalid']) {
            $reason = (string) ($result['reason'] ?? 'not_eligible');

            return $this->apiResponse(INVALID_COUPON_CODE_OR_COUPON_CANNOT_BE_APPLIED_OR_COUPON_USAGE_LIMIT_REACHED, 400, false, ['reason' => $reason, 'code' => 'COUPON_'.strtoupper($reason)]);
        }

        if (isset($result['already_applied']) && $result['already_applied']) {
            return $this->apiResponse(COUPON_ALREADY_APPLIED, 200, true, $result);
        }

        return $this->apiResponse(COUPON_APPLIED_SUCCESSFULLY, 200, true, $result);
    }

    /**
     * My Coupons: assignments + claims for the authenticated user.
     *
     * FINAL BUSINESS CONTRACT Sec 3 (View → Claim → My Coupons → Apply)
     * and Sec 6 (assignment discoverable via relationship/API).
     * Coupon codes are exposed ONLY to their owner (needed for Apply);
     * the public listing (CouponResource) never exposes codes.
     */
    public function myCoupons(Request $request)
    {
        $userId = $request->user()->getKey();

        $assignments = CouponAssignment::query()
            ->where('user_id', $userId)
            ->with('coupon')
            ->orderByDesc('assigned_at')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'coupon_id' => $a->coupon_id,
                'code' => $a->coupon?->code,
                'max_uses' => $a->max_uses,
                'used' => $a->used,
                'remaining' => max(0, (int) $a->max_uses - (int) $a->used),
                'expired' => $a->expires_at !== null && $a->expires_at->isPast(),
                'expires_at' => $a->expires_at?->toIso8601String(),
                'assigned_at' => $a->assigned_at?->toIso8601String(),
            ]);

        $claims = CouponClaim::query()
            ->where('user_id', $userId)
            ->with('coupon')
            ->orderByDesc('claimed_at')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'coupon_id' => $c->coupon_id,
                'code' => $c->coupon?->code,
                'status' => $c->status->value,
                'claimed_at' => $c->claimed_at?->toIso8601String(),
                'expires_at' => $c->expires_at?->toIso8601String(),
                'redeemed_at' => $c->redeemed_at?->toIso8601String(),
            ]);

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'assignments' => $assignments,
            'claims' => $claims,
        ]);
    }

    /**
     * Claim a coupon (targeting system).
     *
     * 201 on success, 409 for a rejected claim with a machine-readable reason,
     * 404 for an unknown coupon, 500 for anything else.
     */
    public function claim(ClaimCouponRequest $request, int $id)
    {
        try {
            $coupon = Coupon::findOrFail($id);
            $user = $request->user();

            $claimService = app(CouponClaimService::class);
            $claim = $claimService->claim($coupon, $user);
            $claim->loadMissing('coupon:id,code');

            return $this->apiResponse(
                COUPON_CLAIMED_SUCCESSFULLY,
                201,
                true,
                CouponClaimResource::make($claim)
            );
        } catch (CouponClaimException $e) {
            // F-11: customer response carries only reason code; internal
            // diagnostics (failed_rules, coupon/user ids) stay in logs.
            Log::info('Coupon claim rejected', [
                'reason' => $e->reason,
                'context' => $e->context,
                'coupon_id' => $id,
                'user_id' => $request->user()?->getKey(),
            ]);

            return $this->apiResponse(
                $this->mapClaimExceptionMessage($e),
                409,
                false,
                ['reason' => $e->reason]
            );
        } catch (ModelNotFoundException $e) {
            return $this->apiResponse(COUPON_NOT_FOUND, 404, false);
        } catch (\Throwable $e) {
            report($e);

            return $this->apiResponse(SOMETHING_WENT_WRONG, 500, false);
        }
    }

    /**
     * Available coupons: personalized discovery for the authenticated user.
     *
     * Advisory only — valid public coupons plus Engine-eligible targeted
     * coupons, with owner-safe shells (never codes, rules, or counters).
     * Claim/apply/checkout revalidate authoritatively.
     */
    public function available(Request $request)
    {
        $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $service = app(AvailableCouponsService::class);
        $result = $service->forUser(
            $request->user(),
            (int) $request->query('page', 1),
            (int) $request->query('limit', config('coupon-distribution.available_default_limit', 15)),
        );

        return $this->apiResponse(FETCH_DATA_SUCCESSFULLY, 200, true, [
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }

    private function mapClaimExceptionMessage(CouponClaimException $e): string
    {
        return match ($e->reason) {
            CouponClaimException::REASON_ALREADY_CLAIMED => COUPON_ALREADY_CLAIMED,
            CouponClaimException::REASON_NOT_ELIGIBLE => COUPON_NOT_ELIGIBLE,
            CouponClaimException::REASON_CLAIM_NOT_REQUIRED => COUPON_CLAIM_NOT_REQUIRED,
            CouponClaimException::REASON_NO_TARGETING => COUPON_NO_TARGETING,
            CouponClaimException::REASON_MAX_CLAIMS_REACHED => COUPON_MAX_CLAIMS_REACHED,
            default => SOMETHING_WENT_WRONG,
        };
    }
}

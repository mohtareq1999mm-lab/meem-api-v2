<?php

namespace Modules\Marketing\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

// Shared form of the in-controller admin checks that legacy repeats in CouponRulesController,
// CouponTargetingController and CouponConfigurationController (authorizeRead/authorizeAdmin).
// A user model always has hasPermissionTo(), so the legacy "type=admin" fallback branch always
// ended in a 403 and is not reproduced as a separate path.
trait AuthorizesCouponAdmin
{
    /**
     * @param  array<int, string>  $extra
     */
    protected function authorizeCouponRead(Request $request, array $extra = []): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }
        try {
            foreach (array_merge(['view-coupons', 'update-coupon', 'create-coupon'], $extra) as $permission) {
                if ($user->hasPermissionTo($permission)) {
                    return;
                }
            }
        } catch (HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            // Fall through to the 403 below (legacy logs and denies).
        }
        abort(403, 'Forbidden. Missing required permission: view-coupons.');
    }

    protected function authorizeCouponWrite(Request $request): void
    {
        $user = $request->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }
        try {
            if ($user->hasPermissionTo('update-coupon') || $user->hasPermissionTo('create-coupon')) {
                return;
            }
        } catch (HttpException $e) {
            throw $e;
        } catch (Throwable $e) {
            // Fall through to the 403 below.
        }
        abort(403, 'Forbidden. Missing required permission: update-coupon.');
    }
}

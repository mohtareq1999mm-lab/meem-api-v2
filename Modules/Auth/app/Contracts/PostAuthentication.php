<?php

namespace Modules\Auth\Contracts;

use Illuminate\Http\Request;
use Modules\Users\Models\User;

/**
 * Post-authentication seam (owner decision, 2026-12-03, option أ for ticket T6).
 *
 * Legacy `App\Services\Customer\PostAuthenticationService` does two things after a customer credential is
 * issued: mobile-customer eligibility (before the credential) and, after it, currency adoption plus the guest
 * cart Login Merge. The Cart and Currency modules do not exist in v2 yet, so the Auth module depends on this
 * interface instead of those services. `Modules\Auth\Services\NullPostAuthentication` is bound by default:
 * eligibility is ported exactly, and `afterAuthentication()` returns null (nothing to merge).
 *
 * When the Cart and Currency tickets land, they bind a real implementation here and every call site below
 * starts working without touching the controllers:
 * - `AuthController::token` (legacy UserController 499, 515)
 * - OTP login and verify (legacy UserController 607, 622, 1051, 1069)
 * - social login and exchange (legacy UserController 1269, 1286; SocialController 115, 191, 209)
 */
interface PostAuthentication
{
    /**
     * The single mobile-customer eligibility decision: tokens and mobile authentication are restricted to
     * active customers.
     */
    public function isEligibleCustomer(?User $user): bool;

    /**
     * Currency adoption, then the guest cart Login Merge, for a successfully authenticated customer.
     *
     * @return array|null the merge payload for the response envelope, or null when there is nothing to merge
     */
    public function afterAuthentication(User $user, ?Request $request = null): ?array;
}

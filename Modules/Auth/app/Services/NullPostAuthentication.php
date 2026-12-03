<?php

namespace Modules\Auth\Services;

use Illuminate\Http\Request;
use Modules\Auth\Contracts\PostAuthentication;
use Modules\Users\Models\User;

/**
 * Default binding for the post-authentication seam (ADR 0029).
 *
 * `isEligibleCustomer()` is the legacy rule ported as-is
 * (legacy `app/Services/Customer/PostAuthenticationService.php` lines 46-51): an active customer.
 * `afterAuthentication()` returns null, which is exactly what legacy returns when there is no guest cart to
 * merge: no `guest_cart_merge` key is added to the response.
 *
 * The currency adoption and the guest cart merge are Cart and Currency work, so they arrive with those modules.
 */
class NullPostAuthentication implements PostAuthentication
{
    public function isEligibleCustomer(?User $user): bool
    {
        return $user !== null
            && $user->type === 'user'
            && (bool) $user->is_active;
    }

    public function afterAuthentication(User $user, ?Request $request = null): ?array
    {
        return null;
    }
}

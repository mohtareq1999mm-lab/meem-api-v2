<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Guest\GuestIdentityService;
use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

/**
 * Parity port of legacy app/Http/Middleware/EncryptCookies.php (all lines).
 *
 * The guest credential and double-submit CSRF cookies are excluded from transport encryption ON PURPOSE:
 *  - the API middleware group can be applied twice on some route families, so EncryptCookies would decrypt
 *    (and strip the value prefix) twice, invalidating the credential;
 *  - the CSRF token must remain readable for double-submit.
 *
 * Confidentiality is preserved by HttpOnly + Secure + SameSite; the database stores only a keyed hash of the
 * guest token, never the raw value.
 */
class EncryptCookies extends Middleware
{
    /**
     * @var array<int, string>
     */
    protected $except = [
        'meem_guest',
        'meem_guest_csrf',
    ];

    /**
     * @param  string  $name
     */
    public function isDisabled($name)
    {
        if (in_array($name, [
            GuestIdentityService::cookieName(),
            GuestIdentityService::csrfCookieName(),
        ], true)) {
            return true;
        }

        return parent::isDisabled($name);
    }
}

<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Keyed-HMAC domains for guest credentials (ADR 0001) — parity port of legacy app/Enums/GuestCredentialDomain.php.
 *
 * The domain value is prepended to the HMAC message, so the same raw value produces a different digest per
 * domain. `Legacy` must stay empty because browser identity cookies and order credentials were persisted under
 * that derivation before this enum existed.
 */
enum GuestCredentialDomain: string
{
    /** Pre-domain derivation shared by browser cookies and order credentials. */
    case Legacy = '';

    /** Native mobile Bearer transport. */
    case Mobile = 'guest-mobile|';

    /** Double-submit CSRF token derived from the identity id. */
    case Csrf = 'guest-csrf|';
}

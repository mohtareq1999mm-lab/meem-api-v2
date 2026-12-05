<?php

namespace App\Services\Digital;

use App\Models\DigitalEntitlement;

// Parity port of legacy app/Services/Digital/DigitalFulfillmentService.php (lines 1-149), revoke() only.
// Deviation S39 (docs/specs/catalog/tickets/K6e-digital-entitlements.md): the rest of the legacy class
// (fulfill, allocateLicenseKeys, the D7 refund interlock) grants entitlements when an order is
// delivered and needs the orders module, which is out of scope in v2. The admin revoke path delegates
// here exactly as legacy does, so revocation keeps its single authority.
class DigitalFulfillmentService
{
    /** Revoke an entitlement: the only status authority the admin surface calls. */
    public function revoke(DigitalEntitlement $entitlement): void
    {
        if ($entitlement->status !== DigitalEntitlement::STATUS_REVOKED) {
            $entitlement->update([
                'status' => DigitalEntitlement::STATUS_REVOKED,
                'revoked_at' => now(),
            ]);
        }
    }
}

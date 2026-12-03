<?php

namespace App\Otp;

use Illuminate\Support\Facades\Log;

// Parity port of Marvel\Otp\StaticBypass (legacy packages/marvel/src/Otp/StaticBypass.php lines 1-125).
// The ONE universal static-bypass check (ADR 0003):
// - hard-blocked in production regardless of environment values;
// - gated only on the Local OTP switch (`auth.local_otp_enabled`);
// - the accepted value is the master OTP when set, else the local code;
// - timing-safe comparison;
// - every acceptance writes one audit line with the actor identifier only.
class StaticBypass
{
    public function accepts($code, string $actorIdentifier): bool
    {
        if (empty($code)) {
            return false;
        }

        $isProduction = function_exists('app') && method_exists(app(), 'environment') ? app()->environment('production') : false;
        if ($isProduction) {
            return false;
        }

        $code = (string) $code;

        $localEnabled = (bool) config('auth.local_otp_enabled', false);
        if (! $localEnabled) {
            return false;
        }

        $masterOtp = (string) config('auth.master_otp', '');
        $localCode = (string) config('auth.local_otp_code', '');
        $expected = $masterOtp !== '' ? $masterOtp : $localCode;

        if ($expected === '' || ! hash_equals($expected, $code)) {
            return false;
        }

        $this->audit($actorIdentifier);

        return true;
    }

    private function audit(string $actorIdentifier): void
    {
        if (! app()->bound('log')) {
            return;
        }

        Log::warning('Static OTP bypass accepted', ['actor' => $actorIdentifier]);
    }
}

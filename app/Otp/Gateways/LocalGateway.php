<?php

namespace App\Otp\Gateways;

use App\Otp\OtpInterface;
use App\Otp\Result;
use Illuminate\Support\Facades\Log;

// Parity port of Marvel\Otp\Gateways\LocalGateway (legacy packages/marvel/src/Otp/Gateways/LocalGateway.php lines 1-100).
// Credential-free dev/test fake: inert in production, accepts only the configured static test code.
class LocalGateway implements OtpInterface
{
    public function __construct()
    {
        // Local gateway requires no external credentials
    }

    public function startVerification($phone_number)
    {
        if ($this->inertInProduction()) {
            return new Result(['Local OTP gateway is disabled in production']);
        }

        // Return a static id for local/testing
        return new Result('local-verification-id');
    }

    public function checkVerification($id, $code, $phone_number)
    {
        if ($id === 'local-verification-id' && $this->isLocalCodeAccepted($code)) {
            return new Result('local-verification-id');
        }

        return new Result(['Invalid code for local verification']);
    }

    public function sendSms($phone_number, $messageBody)
    {
        if ($this->inertInProduction()) {
            return new Result(['Local OTP gateway is disabled in production']);
        }

        return new Result('local-message-sent');
    }

    private function inertInProduction(): bool
    {
        if (! app()->isProduction()) {
            return false;
        }

        Log::warning('The Local OTP gateway is inert in production (ADR-0003): a misconfigured environment is surfacing as failed OTP operations.');

        return true;
    }

    private function isLocalCodeAccepted($code): bool
    {
        if ($this->inertInProduction()) {
            return false;
        }

        if (! config('auth.local_otp_enabled', false)) {
            return false;
        }

        $expected = (string) config('auth.local_otp_code', '');

        if ($expected === '') {
            return false;
        }

        return hash_equals($expected, (string) $code);
    }
}

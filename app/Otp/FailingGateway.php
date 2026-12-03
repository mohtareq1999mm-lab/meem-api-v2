<?php

namespace App\Otp;

// Parity port of Marvel\Otp\FailingGateway (legacy packages/marvel/src/Otp/FailingGateway.php lines 1-50).
// Production fail-loud placeholder: every call throws at call time, so the endpoint's exception handling turns a
// misconfigured gateway into the translated failure response instead of a silent no-op.
class FailingGateway implements OtpInterface
{
    public function __construct(private string $reason) {}

    public function startVerification($phone_number)
    {
        throw new \RuntimeException($this->reason);
    }

    public function checkVerification($id, $code, $phone_number)
    {
        throw new \RuntimeException($this->reason);
    }

    public function sendSms($phone_number, $messageBody)
    {
        throw new \RuntimeException($this->reason);
    }
}

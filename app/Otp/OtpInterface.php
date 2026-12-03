<?php

namespace App\Otp;

// Parity port of Marvel\Otp\OtpInterface (legacy packages/marvel/src/Otp/OtpInterface.php lines 1-30).
interface OtpInterface
{
    /**
     * Start a phone verification process using an external service
     *
     * @return Result
     */
    public function startVerification($phone_number);

    /**
     * Check verification code using an external service
     *
     * @return Result
     */
    public function checkVerification($id, $code, $phone_number);

    /**
     * Send an SMS message to the given phone number.
     *
     * @return mixed
     */
    public function sendSms($phone_number, $messageBody);
}

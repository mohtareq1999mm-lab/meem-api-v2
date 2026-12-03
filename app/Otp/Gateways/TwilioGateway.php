<?php

namespace App\Otp\Gateways;

use App\Otp\OtpInterface;
use App\Otp\Result;
use Twilio\Exceptions\ConfigurationException;
use Twilio\Exceptions\TwilioException;
use Twilio\Rest\Client;

// Parity port of Marvel\Otp\Gateways\TwilioGateway (legacy packages/marvel/src/Otp/Gateways/TwilioGateway.php lines 1-119).
// Twilio Verify V2. Provider failures come back as Result::providerError so callers can tell an outage from a wrong code.
class TwilioGateway implements OtpInterface
{
    /**
     * @var Client
     */
    private $client;

    /**
     * @var string
     */
    private $verification_sid;

    /**
     * @throws ConfigurationException
     */
    public function __construct($client = null, ?string $verification_sid = null)
    {
        if ($client === null) {
            $sid = config('services.twilio.account_sid');
            $token = config('services.twilio.auth_token');
            $client = new Client($sid, $token);
        }
        $this->client = $client;
        $this->verification_sid = $verification_sid ?: config('services.twilio.verification_sid');
    }

    public function startVerification($phone_number)
    {
        try {
            $verification = $this->client->verify->v2->services($this->verification_sid)
                ->verifications
                ->create($phone_number, 'sms');

            return new Result($verification->sid);
        } catch (TwilioException $exception) {
            return Result::providerError(["Verification failed to start: {$exception->getMessage()}"]);
        }
    }

    public function checkVerification($id, $code, $phone_number)
    {
        try {
            $verification_check = $this->client->verify->v2->services($this->verification_sid)
                ->verificationChecks
                ->create(['to' => $phone_number, 'code' => $code]);
            if ($verification_check->status === 'approved') {
                return new Result($verification_check->sid);
            }

            return new Result(['Verification check failed: Invalid code.']);
        } catch (TwilioException $exception) {
            return Result::providerError(["Verification check failed: {$exception->getMessage()}"]);
        }
    }

    public function sendSms($phone_number, $messageBody): Result
    {
        try {
            $message = $this->client->messages->create(
                "+$phone_number",
                [
                    'from' => config('services.twilio.from'),
                    'body' => $messageBody,
                ]
            );

            return new Result($message->sid);
        } catch (TwilioException $exception) {
            return Result::providerError(["Message failed to send: {$exception->getMessage()}"]);
        }
    }
}

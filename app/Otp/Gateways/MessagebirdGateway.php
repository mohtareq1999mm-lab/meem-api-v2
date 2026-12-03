<?php

namespace App\Otp\Gateways;

use App\Otp\OtpInterface;
use App\Otp\Result;
use Exception;
use MessageBird\Client;
use MessageBird\Objects\Message;
use MessageBird\Objects\Verify;

// Parity port of Marvel\Otp\Gateways\MessagebirdGateway (legacy packages/marvel/src/Otp/Gateways/MessagebirdGateway.php lines 1-78).
// Legacy never installs the MessageBird SDK (it is in no composer.json), so in legacy this class cannot be constructed
// and the container falls back to LocalGateway (non-production) or FailingGateway (production). Ported as-is: the
// missing-package behavior is legacy's own, and the class is only reached when ACTIVE_OTP_GATEWAY=messagebird.
class MessagebirdGateway implements OtpInterface
{
    /**
     * @var Client
     */
    private $client;

    public function __construct()
    {
        $api_key = config('services.messagebird.api_key');
        $this->client = new Client($api_key);
    }

    public function startVerification($phone_number)
    {
        try {
            $verify = new Verify;
            $verify->originator = config('services.messagebird.originator');
            $verify->recipient = $phone_number;
            $result = $this->client->verify->create($verify);

            return new Result($result->getId());
        } catch (Exception $exception) {
            return Result::providerError(["Verification failed to start: {$exception->getMessage()}"]);
        }
    }

    public function checkVerification($id, $code, $phone_number)
    {
        try {
            $this->client->verify->verify($id, $code);

            return new Result('success');
        } catch (Exception $exception) {
            return Result::providerError(["Verification check failed: {$exception->getMessage()}"]);
        }
    }

    public function sendSms($phone_number, $messageBody)
    {
        try {
            $message = new Message;
            $message->originator = config('services.messagebird.originator');
            $message->recipients = [$phone_number];
            $message->body = $message;
            $this->client->messages->create($messageBody);

            return new Result('success');
        } catch (Exception $exception) {
            return Result::providerError(["Verification check failed: {$exception->getMessage()}"]);
        }
    }
}

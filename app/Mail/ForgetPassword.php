<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

// Parity port of Marvel\Mail\ForgetPassword (legacy packages/marvel/src/Mail/ForgetPassword.php lines 1-38).
// Only the namespace changes (ADR 0031).
class ForgetPassword extends Mailable
{
    use Queueable, SerializesModels;

    public $token;

    public function __construct($token)
    {
        $this->token = $token;
    }

    public function build()
    {
        return $this->from(config('mail.from.address'), config('mail.from.name'))
            ->subject(__('Password Reset Token'))
            ->markdown('emails.forget-password')
            ->with([
                'token' => $this->token,
            ]);
    }
}

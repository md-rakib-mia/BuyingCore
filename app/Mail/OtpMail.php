<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Carries a plain one-time code, so it is deliberately NOT queued: a queued job would write the
 * code into the jobs table. It is always sent inside the request that issued it.
 *
 * Note: with MAIL_MAILER=log the code lands in the log file. Use that only on a development machine.
 */
class OtpMail extends Mailable
{
    public function __construct(
        public readonly string $name,
        public readonly string $code,
        public readonly int $expiresInMinutes,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your BuyingCore verification code');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.otp');
    }
}

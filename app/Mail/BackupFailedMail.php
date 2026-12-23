<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent to BACKUP_ALERT_EMAIL when a scheduled backup or restore check fails. Never contains data. */
class BackupFailedMail extends Mailable
{
    public function __construct(public readonly string $what, public readonly string $reason)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[BuyingCore] '.$this->what.' FAILED');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.backup-failed');
    }
}

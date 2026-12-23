<?php

namespace App\Support;

/**
 * What BuyingCore can honestly say about an email.
 *
 * "Sent" means the message was accepted by the configured mail transport without an error. It does
 * NOT mean the recipient received it: SMTP delivery, spam filtering and bounces happen later and are
 * invisible to the application. "Queued" means a queue job exists, nothing more.
 */
enum MailOutcome: string
{
    case Sent = 'sent';
    case Queued = 'queued';
    case Skipped = 'skipped';
    case Failed = 'failed';

    /** Wording that is safe to show to a user. Never says "delivered". */
    public function label(): string
    {
        return match ($this) {
            self::Sent => 'handed to the mail server',
            self::Queued => 'queued for sending',
            self::Skipped => 'not sent because no verified email address is on file',
            self::Failed => 'could not be sent',
        };
    }

    public function isProblem(): bool
    {
        return $this === self::Failed;
    }
}

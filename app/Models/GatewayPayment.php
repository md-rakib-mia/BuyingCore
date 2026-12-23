<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attempt to pay an invoice online. Changed only by OnlinePaymentService. */
class GatewayPayment extends Model
{
    public const INITIATED = 'initiated';
    public const PAID = 'paid';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const REVIEW = 'review';

    public const LABELS = [
        self::INITIATED => 'Waiting for payment', self::PAID => 'Paid', self::FAILED => 'Failed',
        self::CANCELLED => 'Cancelled', self::REVIEW => 'Needs review',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'completed_at' => 'datetime', 'last_checked_at' => 'datetime', 'risk_level' => 'integer'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** Paid and review never change again. */
    public function isFinal(): bool
    {
        return in_array($this->status, [self::PAID, self::REVIEW], true);
    }

    public function statusLabel(): string
    {
        return self::LABELS[$this->status] ?? $this->status;
    }
}

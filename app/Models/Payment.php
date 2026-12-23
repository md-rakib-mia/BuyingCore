<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class Payment extends Model
{
    public const METHOD_LABELS = [
        'cash' => 'Cash',
        'bank' => 'Bank',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'cheque' => 'Cheque',
        'online' => 'Online payment',
    ];

    protected $fillable = [
        'invoice_id',
        'amount',
        'method',
        'payment_date',
        'reference_number',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payment_date' => 'date',
            'notes' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        // Payments are append-only so the money trail cannot be rewritten.
        static::updating(function () {
            throw new LogicException('Payments cannot be modified once recorded.');
        });

        static::deleting(function () {
            throw new LogicException('Payments cannot be deleted.');
        });
    }

    /** The payment this row cancels (set only on reversal rows). */
    public function reversedPayment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_payment_id');
    }

    /** The reversal row that cancels this payment, if any. */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_payment_id');
    }

    public function isReversal(): bool
    {
        return $this->reverses_payment_id !== null;
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function methodLabel(): string
    {
        return self::METHOD_LABELS[$this->method] ?? ucfirst((string) $this->method);
    }
}

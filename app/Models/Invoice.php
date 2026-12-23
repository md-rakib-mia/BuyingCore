<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Invoice extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_PARTIAL = 'partial';
    public const PAYMENT_PAID = 'paid';

    public const DISCOUNT_NONE = 'none';
    public const DISCOUNT_FIXED = 'fixed';
    public const DISCOUNT_PERCENT = 'percent';

    /**
     * Not fillable on purpose: invoice_number, status, payment_status,
     * subtotal, discount_amount, total, amount_paid. The invoice service
     * computes these so they cannot be set from a request.
     */
    protected $fillable = [
        'order_id',
        'customer_id',
        'billing_address',
        'discount_type',
        'discount_value',
        'issue_date',
        'due_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'billing_address' => 'encrypted',
            'issue_date' => 'date',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // After the draft stage only payment bookkeeping and cancellation may change, and a cancelled
        // invoice not at all. A direct ->update($input) therefore cannot rewrite an issued invoice.
        static::updating(function (Invoice $invoice) {
            $original = $invoice->getOriginal('status');

            if ($original === self::STATUS_DRAFT) {
                return;
            }

            $changed = array_diff(array_keys($invoice->getDirty()), ['updated_at']);
            $allowed = $original === self::STATUS_CANCELLED
                ? []
                : ['status', 'payment_status', 'amount_paid', 'cancelled_at', 'cancel_reason'];

            if (array_diff($changed, $allowed) !== []) {
                throw new LogicException('An issued or cancelled invoice cannot be edited. Cancel it and create a new one.');
            }
        });

        // Financial history is never destroyed. Cancel the invoice instead.
        static::deleting(function () {
            throw new LogicException('Invoices cannot be deleted. Cancel the invoice instead.');
        });
    }

    // ----- Relationships -----

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    // ----- State helpers -----

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isIssued(): bool
    {
        return $this->status === self::STATUS_ISSUED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /** Outstanding balance: total minus recorded payments. */
    public function balance(): string
    {
        return Money::sub((string) $this->total, (string) $this->amount_paid);
    }

    /** Issued, unpaid or partly paid, and past its due date. A fully paid invoice is never overdue. */
    public function isOverdue(): bool
    {
        return $this->isIssued()
            && $this->payment_status !== self::PAYMENT_PAID
            && Money::isPositive($this->balance())
            && $this->due_date !== null
            && $this->due_date->lt(today());
    }

    // ----- Scopes -----

    public function scopeForCustomer(Builder $query, User $user): Builder
    {
        return $query->where('customer_id', $user->id);
    }

    /** Issued invoices with money still owed. */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ISSUED)
            ->whereColumn('total', '>', 'amount_paid');
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->outstanding()
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today());
    }
}

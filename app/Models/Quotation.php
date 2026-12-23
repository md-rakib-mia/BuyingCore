<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';

    public const LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_SENT => 'Sent',
        self::STATUS_ACCEPTED => 'Accepted',
        self::STATUS_REJECTED => 'Rejected',
    ];

    /** quotation_number, enquiry_id, customer_id, status, total, decision fields and order_id are set by the service. */
    protected $fillable = ['valid_until', 'notes'];

    protected function casts(): array
    {
        return [
            'valid_until' => 'date',
            'total' => 'decimal:2',
            'notes' => 'encrypted',
            'sent_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    /** Sent, and the validity date has passed. A late acceptance is refused, not silently honoured. */
    public function isExpired(): bool
    {
        return $this->isSent() && $this->valid_until !== null && $this->valid_until->lt(today());
    }

    public function canDecide(): bool
    {
        return $this->isSent() && ! $this->isExpired();
    }

    public function canConvert(): bool
    {
        return $this->status === self::STATUS_ACCEPTED && $this->order_id === null;
    }

    public function statusLabel(): string
    {
        return $this->isExpired() ? 'Expired' : (self::LABELS[$this->status] ?? ucfirst((string) $this->status));
    }

    public function scopeForCustomer(Builder $query, User $user): Builder
    {
        return $query->where('customer_id', $user->id);
    }

    /** What a buyer may see: everything except drafts. */
    public function scopeVisibleToCustomer(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_DRAFT);
    }
}

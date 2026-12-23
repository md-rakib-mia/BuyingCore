<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A buyer's Master L/C or sales contract. Amounts are in the L/C's own currency. */
class ExportLc extends Model
{
    public const KIND_MASTER_LC = 'master_lc';
    public const KIND_SALES_CONTRACT = 'sales_contract';

    public const KIND_LABELS = [
        self::KIND_MASTER_LC => 'Master L/C',
        self::KIND_SALES_CONTRACT => 'Sales contract',
    ];

    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'Open',
        self::STATUS_CLOSED => 'Closed',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const TERMS_AT_SIGHT = 'at_sight';
    public const TERMS_USANCE = 'usance';

    /** status, status_reason and created_by are set by LcService only. */
    protected $fillable = [
        'lc_number', 'kind', 'customer_id', 'issuing_bank', 'advising_bank', 'currency', 'amount',
        'tolerance_percent', 'issue_date', 'latest_shipment_date', 'expiry_date', 'payment_terms', 'usance_days', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'tolerance_percent' => 'decimal:2',
            'issue_date' => 'date',
            'latest_shipment_date' => 'date',
            'expiry_date' => 'date',
            'usance_days' => 'integer',
            'notes' => 'encrypted',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function backToBackLcs(): HasMany
    {
        return $this->hasMany(BackToBackLc::class)->orderBy('id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(ExportShipment::class)->orderByDesc('id');
    }

    /** Value of issued and shipped invoices against this L/C, in minor units. Drafts and cancelled shipments do not count. */
    public function invoicedMinor(?int $exceptShipmentId = null): int
    {
        $sum = 0;

        foreach ($this->shipments()->counted()->get(['id', 'total']) as $shipment) {
            if ($exceptShipmentId === null || $shipment->id !== $exceptShipmentId) {
                $sum += Money::toMinor((string) $shipment->total);
            }
        }

        return $sum;
    }

    /** What may still be invoiced: amount plus tolerance minus invoiced value, never below zero. */
    public function remainingMinor(?int $exceptShipmentId = null): int
    {
        return max(0, $this->limitMinor() - $this->invoicedMinor($exceptShipmentId));
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function kindLabel(): string
    {
        return self::KIND_LABELS[$this->kind] ?? $this->kind;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    /** Value that may be shipped: the amount plus the tolerance, in minor units, rounded down. */
    public function limitMinor(): int
    {
        $basisPoints = (int) round(((float) $this->tolerance_percent) * 100);

        return intdiv(Money::toMinor((string) $this->amount) * (10000 + $basisPoints), 10000);
    }

    /** Total of Back-to-Back L/Cs that are not cancelled, in minor units. */
    public function activeB2bMinor(?int $exceptId = null): int
    {
        $sum = 0;

        foreach ($this->backToBackLcs()->where('status', '!=', BackToBackLc::STATUS_CANCELLED)->get(['id', 'amount']) as $b2b) {
            if ($exceptId === null || $b2b->id !== $exceptId) {
                $sum += Money::toMinor((string) $b2b->amount);
            }
        }

        return $sum;
    }

    /** Days until the latest shipment date (negative when passed). */
    public function daysToLatestShipment(): int
    {
        return (int) today()->diffInDays($this->latest_shipment_date, false);
    }

    public function daysToExpiry(): int
    {
        return (int) today()->diffInDays($this->expiry_date, false);
    }

    /** True when an open L/C is close to, or past, its latest shipment date or expiry. */
    public function needsAttention(): bool
    {
        $warn = (int) config('buyingcore.lc.warn_days');

        return $this->isOpen() && ($this->daysToLatestShipment() <= $warn || $this->daysToExpiry() <= $warn);
    }
}

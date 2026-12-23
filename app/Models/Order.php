<?php

namespace App\Models;

use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PLACED = 'placed';
    public const STATUS_IN_PRODUCTION = 'in_production';
    public const STATUS_READY = 'ready';
    public const STATUS_DISPATCHED = 'dispatched';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PLACED,
        self::STATUS_IN_PRODUCTION,
        self::STATUS_READY,
        self::STATUS_DISPATCHED,
        self::STATUS_DELIVERED,
        self::STATUS_CANCELLED,
    ];

    /** The customer-facing timeline, in order. Cancelled sits outside it. */
    public const TIMELINE = [
        self::STATUS_PLACED,
        self::STATUS_IN_PRODUCTION,
        self::STATUS_READY,
        self::STATUS_DISPATCHED,
        self::STATUS_DELIVERED,
    ];

    public const LABELS = [
        self::STATUS_PLACED => 'Placed',
        self::STATUS_IN_PRODUCTION => 'In Production',
        self::STATUS_READY => 'Ready',
        self::STATUS_DISPATCHED => 'Dispatched',
        self::STATUS_DELIVERED => 'Delivered',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    /**
     * Allowed status transitions. Who may perform a transition (for example,
     * cancelling after production has started) is decided by OrderPolicy.
     */
    public const TRANSITIONS = [
        self::STATUS_PLACED => [self::STATUS_IN_PRODUCTION, self::STATUS_CANCELLED],
        self::STATUS_IN_PRODUCTION => [self::STATUS_READY, self::STATUS_CANCELLED],
        self::STATUS_READY => [self::STATUS_DISPATCHED],
        self::STATUS_DISPATCHED => [self::STATUS_DELIVERED],
        self::STATUS_DELIVERED => [],
        self::STATUS_CANCELLED => [],
    ];

    /**
     * Not fillable on purpose: order_number, status, placed_at, created_by,
     * cancelled_at, cancel_reason. Services set those explicitly.
     */
    protected $fillable = [
        'customer_id',
        'customer_name',
        'delivery_address',
        'contact_number',
        'requested_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'delivery_address' => 'encrypted',
            'contact_number' => 'encrypted',
            'requested_date' => 'date',
            'placed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Order $order) {
            if ($order->isDirty('contact_number')) {
                $normalized = PhoneNumber::normalize($order->contact_number);

                if ($normalized !== null) {
                    $order->contact_number = $normalized;
                }

                $order->contact_index = $normalized === null ? null : PhoneNumber::blindIndex($normalized);
            }
        });
    }

    // ----- Relationships -----

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function assignedFactory(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'factory_id')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function productionEntries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function taMilestones(): HasMany
    {
        return $this->hasMany(TaMilestone::class)->orderBy('planned_date')->orderBy('id');
    }

    public function followUpTasks(): HasMany
    {
        return $this->hasMany(FollowUpTask::class);
    }

    // ----- Status helpers -----

    public function statusLabel(): string
    {
        return self::LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    // ----- Totals (decimal-safe) -----

    public function totalQuantity(): int
    {
        return (int) $this->items->sum('quantity');
    }

    public function totalAmount(): string
    {
        $total = '0.00';

        foreach ($this->items as $item) {
            $total = Money::add($total, $item->lineTotal());
        }

        return $total;
    }

    // ----- Scopes -----

    /** Ownership scope: only this customer's orders. */
    public function scopeForCustomer(Builder $query, User $user): Builder
    {
        return $query->where('customer_id', $user->id);
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';
        $phoneIndex = PhoneNumber::lookupIndex($term);

        return $query->where(function (Builder $q) use ($like, $phoneIndex) {
            $q->where('order_number', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhereHas('invoices', fn (Builder $i) => $i->where('invoice_number', 'like', $like));

            if ($phoneIndex !== null) {
                $q->orWhere('contact_index', $phoneIndex);
            }
        });
    }
}

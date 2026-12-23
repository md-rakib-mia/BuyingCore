<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    public const STATUS_PENDING_DISPATCH = 'pending_dispatch';
    public const STATUS_IN_TRANSIT = 'in_transit';
    public const STATUS_OUT_FOR_DELIVERY = 'out_for_delivery';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_DELAYED = 'delayed';

    public const STATUSES = [
        self::STATUS_PENDING_DISPATCH,
        self::STATUS_IN_TRANSIT,
        self::STATUS_OUT_FOR_DELIVERY,
        self::STATUS_DELIVERED,
        self::STATUS_DELAYED,
    ];

    public const LABELS = [
        self::STATUS_PENDING_DISPATCH => 'Pending Dispatch',
        self::STATUS_IN_TRANSIT => 'In Transit',
        self::STATUS_OUT_FOR_DELIVERY => 'Out for Delivery',
        self::STATUS_DELIVERED => 'Delivered',
        self::STATUS_DELAYED => 'Delayed',
    ];

    public const TRANSITIONS = [
        self::STATUS_PENDING_DISPATCH => [self::STATUS_IN_TRANSIT, self::STATUS_DELAYED],
        self::STATUS_IN_TRANSIT => [self::STATUS_OUT_FOR_DELIVERY, self::STATUS_DELIVERED, self::STATUS_DELAYED],
        self::STATUS_OUT_FOR_DELIVERY => [self::STATUS_DELIVERED, self::STATUS_DELAYED],
        self::STATUS_DELAYED => [self::STATUS_IN_TRANSIT, self::STATUS_OUT_FOR_DELIVERY, self::STATUS_DELIVERED],
        self::STATUS_DELIVERED => [],
    ];

    protected $fillable = [
        'order_id',
        'courier',
        'tracking_code',
        'challan_number',
        'delivery_quantity',
        'dispatch_date',
        'expected_delivery_date',
        'actual_delivery_date',
        'delivery_address',
        'contact_number',
        'latitude',
        'longitude',
        'status',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'delivery_quantity' => 'integer',
            'dispatch_date' => 'date',
            'expected_delivery_date' => 'date',
            'actual_delivery_date' => 'date',
            'delivery_address' => 'encrypted',
            'contact_number' => 'encrypted',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function hasValidCoordinates(): bool
    {
        if ($this->latitude === null || $this->longitude === null) {
            return false;
        }

        return abs((float) $this->latitude) <= 90 && abs((float) $this->longitude) <= 180;
    }

    /** True once the goods have left: a delivery_out stock movement exists for this delivery. */
    public function isDispatched(): bool
    {
        return InventoryMovement::query()
            ->where('reference_type', InventoryMovement::REF_DELIVERY)
            ->where('reference_id', $this->id)
            ->exists();
    }

    /** Deliveries whose goods have left (see isDispatched). */
    public function scopeDispatched(Builder $query): Builder
    {
        return $query->whereExists(function ($sub) {
            $sub->selectRaw('1')
                ->from('inventory_movements')
                ->whereColumn('inventory_movements.reference_id', 'deliveries.id')
                ->where('inventory_movements.reference_type', InventoryMovement::REF_DELIVERY);
        });
    }

    /** Ownership scope through the parent order. */
    public function scopeForCustomer(Builder $query, User $user): Builder
    {
        return $query->whereHas('order', fn (Builder $o) => $o->where('customer_id', $user->id));
    }

    /** Marked delayed, or past the expected date and not yet delivered. */
    public function scopeDelayed(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', self::STATUS_DELAYED)
                ->orWhere(function (Builder $late) {
                    $late->where('status', '!=', self::STATUS_DELIVERED)
                        ->whereNotNull('expected_delivery_date')
                        ->whereDate('expected_delivery_date', '<', today());
                });
        });
    }
}

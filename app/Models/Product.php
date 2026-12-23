<?php

namespace App\Models;

use App\Services\StockReservation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    public const BADGES = ['new', 'sale', 'hot', 'trending'];

    protected $fillable = [
        'category_id',
        'sku',
        'name',
        'slug',
        'description',
        'image_path',
        'unit_price',
        'original_price',
        'badge',
        'colors',
        'sizes',
        'is_active',
        'is_listed',
        'is_made_to_order',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'original_price' => 'decimal:2',
            'colors' => 'array',
            'sizes' => 'array',
            'is_active' => 'boolean',
            'is_listed' => 'boolean',
            'is_made_to_order' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(
            fn () => $this->image_path ? Storage::disk('public')->url($this->image_path) : null
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Active and shown in the public catalogue and the customer order form (not buyer-specific styles). */
    public function scopeListed(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('is_listed', true);
    }

    /**
     * Adds `stock_on_hand` (sum of ledger movements) and `reserved_quantity` (pieces claimed by
     * open orders, see StockReservation) attributes.
     */
    public function scopeWithStock(Builder $query): Builder
    {
        $query->withSum('inventoryMovements as stock_on_hand', 'quantity');

        return $query->addSelect(DB::raw(StockReservation::reservedSql('products.id').' as reserved_quantity'));
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('name', 'like', '%'.$term.'%')
                ->orWhere('sku', 'like', '%'.$term.'%');
        });
    }

    public function stockOnHand(): int
    {
        if (array_key_exists('stock_on_hand', $this->attributes)) {
            return (int) $this->attributes['stock_on_hand'];
        }

        return (int) $this->inventoryMovements()->sum('quantity');
    }

    /** Pieces of a stock-only product already claimed by open orders. Always 0 for made-to-order products. */
    public function reservedQuantity(): int
    {
        if ($this->is_made_to_order) {
            return 0;
        }

        if (array_key_exists('reserved_quantity', $this->attributes)) {
            return max(0, (int) $this->attributes['reserved_quantity']);
        }

        return app(StockReservation::class)->reserved((int) $this->id);
    }

    /** Stock on hand minus what open orders have claimed (never below zero). */
    public function availableStock(): int
    {
        return max(0, $this->stockOnHand() - $this->reservedQuantity());
    }

    /** Active, and either made-to-order or with unreserved stock. */
    public function isOrderable(): bool
    {
        return $this->is_active && ($this->is_made_to_order || $this->availableStock() > 0);
    }

    public function isOnSale(): bool
    {
        return $this->original_price !== null
            && Money::cmp((string) $this->original_price, (string) $this->unit_price) > 0;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One goods-received entry. Append-only. */
class PurchaseReceipt extends Model
{
    protected $fillable = ['purchase_order_id', 'purchase_order_item_id', 'quantity', 'received_on'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'received_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Goods receipts cannot be modified once recorded.'));
        static::deleting(fn () => throw new LogicException('Goods receipts cannot be deleted.'));
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}

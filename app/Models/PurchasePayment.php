<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Money paid to a supplier. Append-only, like customer payments. */
class PurchasePayment extends Model
{
    protected $fillable = ['purchase_order_id', 'amount', 'method', 'payment_date', 'reference_number', 'notes'];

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
        static::updating(fn () => throw new LogicException('Supplier payments cannot be modified once recorded.'));
        static::deleting(fn () => throw new LogicException('Supplier payments cannot be deleted.'));
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function methodLabel(): string
    {
        return Payment::METHOD_LABELS[$this->method] ?? ucfirst((string) $this->method);
    }
}

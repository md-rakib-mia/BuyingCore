<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One stock receipt, issue or adjustment. Never edited or deleted. Created by MaterialService only. */
class MaterialMovement extends Model
{
    public const TYPE_RECEIPT = 'receipt';
    public const TYPE_ISSUE = 'issue';
    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $fillable = ['type', 'quantity_milli', 'moved_on', 'note'];

    protected function casts(): array
    {
        return ['quantity_milli' => 'integer', 'moved_on' => 'date'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

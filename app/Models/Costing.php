<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Internal cost sheet for a style. Customers never see it. Figures are computed by CostingService. */
class Costing extends Model
{
    public const CATEGORIES = [
        'fabric' => 'Fabric',
        'trims' => 'Trims',
        'accessories' => 'Accessories',
        'packaging' => 'Packaging',
        'cm' => 'Cutting & making (CM)',
        'testing' => 'Testing / inspection',
        'freight' => 'Freight / local transport',
        'other' => 'Other',
    ];

    protected $fillable = ['notes'];

    protected function casts(): array
    {
        return [
            'margin_percent' => 'decimal:2',
            'cost_per_piece' => 'decimal:2',
            'price_per_piece' => 'decimal:2',
            'notes' => 'encrypted',
        ];
    }

    public function style(): BelongsTo
    {
        return $this->belongsTo(Style::class);
    }

    public function assignedFactory(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(CostingItem::class)->orderBy('id');
    }
}

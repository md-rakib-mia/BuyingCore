<?php

namespace App\Models;

use App\Services\BomService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One material line of a style's bill of materials. Created by BomService only. */
class StyleBomLine extends Model
{
    protected $fillable = ['category', 'description', 'unit', 'consumption', 'wastage_percent', 'unit_price'];

    protected function casts(): array
    {
        return ['consumption' => 'decimal:4', 'wastage_percent' => 'decimal:2', 'unit_price' => 'decimal:4'];
    }

    public function style(): BelongsTo
    {
        return $this->belongsTo(Style::class);
    }

    /** Cost per finished piece in paisa, rounded half-up once. */
    public function costMinor(): int
    {
        return BomService::lineCostMinor((string) $this->consumption, (string) $this->wastage_percent, (string) $this->unit_price);
    }
}

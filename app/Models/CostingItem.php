<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CostingItem extends Model
{
    protected $fillable = ['costing_id', 'category', 'description', 'cost_per_piece'];

    protected function casts(): array
    {
        return ['cost_per_piece' => 'decimal:2'];
    }

    public function costing(): BelongsTo
    {
        return $this->belongsTo(Costing::class);
    }

    public function categoryLabel(): string
    {
        return Costing::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }
}

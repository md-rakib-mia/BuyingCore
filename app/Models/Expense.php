<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An operating expense. Voided (with a reason) rather than edited or deleted. */
class Expense extends Model
{
    public const CATEGORY_LABELS = [
        'office' => 'Office',
        'transport' => 'Transport',
        'production' => 'Production',
        'salary' => 'Salary',
        'utility' => 'Utility',
        'other' => 'Other',
    ];

    /** recorded_by and the void fields are not fillable. */
    protected $fillable = [
        'expense_date',
        'category',
        'amount',
        'method',
        'reference_number',
        'description',
        'supplier_id',
        'order_id',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'voided_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORY_LABELS[$this->category] ?? ucfirst((string) $this->category);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }
}

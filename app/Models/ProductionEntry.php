<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionEntry extends Model
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_IN_PRODUCTION = 'in_production';
    public const STATUS_QUALITY_CHECK = 'quality_check';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_DELAYED = 'delayed';

    public const STATUSES = [
        self::STATUS_QUEUED,
        self::STATUS_IN_PRODUCTION,
        self::STATUS_QUALITY_CHECK,
        self::STATUS_COMPLETED,
        self::STATUS_DELAYED,
    ];

    protected $fillable = [
        'order_id',
        'order_item_id',
        'description',
        'assigned_to',
        'started_at',
        'finished_at',
        'produced_quantity',
        'status',
        'progress_percent',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'produced_quantity' => 'integer',
            'progress_percent' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }
}

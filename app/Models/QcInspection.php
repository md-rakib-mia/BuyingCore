<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QcInspection extends Model
{
    public const TYPE_INLINE = 'inline';
    public const TYPE_FINAL = 'final';
    public const TYPE_PRE_SHIPMENT = 'pre_shipment';

    public const TYPE_LABELS = [
        self::TYPE_INLINE => 'Inline',
        self::TYPE_FINAL => 'Final',
        self::TYPE_PRE_SHIPMENT => 'Pre-shipment',
    ];

    public const RESULT_PASSED = 'passed';
    public const RESULT_FAILED = 'failed';
    public const RESULT_HOLD = 'hold';

    public const RESULT_LABELS = [
        self::RESULT_PASSED => 'Passed',
        self::RESULT_FAILED => 'Failed',
        self::RESULT_HOLD => 'On hold',
    ];

    /** inspector_id is set by the service, never from the request. */
    protected $fillable = [
        'order_id',
        'order_item_id',
        'inspection_type',
        'inspected_on',
        'lot_size',
        'sample_size',
        'critical_defects',
        'major_defects',
        'minor_defects',
        'result',
        'remarks',
    ];
    // aql_major, aql_minor, accept_major, accept_minor and code_letter are set by QcService::recordAql only.

    protected function casts(): array
    {
        return [
            'inspected_on' => 'date',
            'aql_major' => 'decimal:1',
            'aql_minor' => 'decimal:1',
            'accept_major' => 'integer',
            'accept_minor' => 'integer',
            'lot_size' => 'integer',
            'sample_size' => 'integer',
            'critical_defects' => 'integer',
            'major_defects' => 'integer',
            'minor_defects' => 'integer',
            'remarks' => 'encrypted',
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

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function defects(): HasMany
    {
        return $this->hasMany(QcDefect::class)->orderBy('id');
    }

    /** True when the verdict was calculated from an AQL plan (not typed by the inspector). */
    public function isAql(): bool
    {
        return $this->aql_major !== null;
    }

    public function totalDefects(): int
    {
        return (int) $this->critical_defects + (int) $this->major_defects + (int) $this->minor_defects;
    }

    /** Defective pieces as a percentage of the sample, one decimal. Zero when the sample is empty. */
    public function defectRate(): float
    {
        return $this->sample_size > 0 ? round($this->totalDefects() / $this->sample_size * 100, 1) : 0.0;
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->inspection_type] ?? ucfirst((string) $this->inspection_type);
    }

    public function resultLabel(): string
    {
        return self::RESULT_LABELS[$this->result] ?? ucfirst((string) $this->result);
    }
}

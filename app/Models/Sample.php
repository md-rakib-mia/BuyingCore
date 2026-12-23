<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sample extends Model
{
    public const TYPE_LABELS = [
        'proto' => 'Proto sample',
        'fit' => 'Fit sample',
        'pre_production' => 'Pre-production (PP) sample',
        'shipment' => 'Shipment sample',
    ];

    public const STATUS_REQUESTED = 'requested';
    public const STATUS_IN_DEVELOPMENT = 'in_development';
    public const STATUS_SENT = 'sent';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const STATUS_LABELS = [
        self::STATUS_REQUESTED => 'Requested',
        self::STATUS_IN_DEVELOPMENT => 'In development',
        self::STATUS_SENT => 'Sent to buyer',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_REJECTED => 'Rejected (revision needed)',
    ];

    /** status, dates and created_by are set by SampleService. */
    protected $fillable = ['style_id', 'sample_type', 'due_date', 'comments'];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'sent_on' => 'date',
            'decided_on' => 'date',
            'comments' => 'encrypted',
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

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->sample_type] ?? ucfirst((string) $this->sample_type);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_REJECTED], true);
    }
}

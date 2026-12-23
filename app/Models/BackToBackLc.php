<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Back-to-Back L/C opened against a Master L/C to buy materials. Same currency as its Master L/C. */
class BackToBackLc extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_SETTLED = 'settled';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'Open',
        self::STATUS_SETTLED => 'Settled',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const PURPOSE_LABELS = [
        'fabric' => 'Fabric',
        'yarn' => 'Yarn',
        'trims' => 'Trims & accessories',
        'other' => 'Other',
    ];

    /** export_lc_id, currency, status and created_by are set by LcService only. */
    protected $fillable = [
        'lc_number', 'supplier_id', 'purpose', 'issuing_bank', 'amount', 'issue_date', 'expiry_date', 'maturity_date', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'maturity_date' => 'date',
            'settled_on' => 'date',
            'notes' => 'encrypted',
        ];
    }

    public function exportLc(): BelongsTo
    {
        return $this->belongsTo(ExportLc::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function purposeLabel(): string
    {
        return self::PURPOSE_LABELS[$this->purpose] ?? $this->purpose;
    }
}

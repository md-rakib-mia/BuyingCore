<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A compliance certificate of a factory (BSCI, WRAP, OEKO-TEX, fire licence, ...). Created by FactoryComplianceService only. */
class FactoryCertificate extends Model
{
    public const EXPIRING_DAYS = 30;

    public const TYPES = ['BSCI', 'WRAP', 'SEDEX / SMETA', 'OEKO-TEX', 'GOTS', 'ISO 9001', 'ISO 14001', 'Fire licence', 'Trade licence', 'Other'];

    protected $fillable = ['type', 'reference', 'issued_on', 'expires_on', 'notes'];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** valid, expiring (within 30 days) or expired. A certificate is valid through its expiry date. */
    public function status(): string
    {
        $today = today();

        if ($this->expires_on->lt($today)) {
            return 'expired';
        }

        return $this->expires_on->lte($today->copy()->addDays(self::EXPIRING_DAYS)) ? 'expiring' : 'valid';
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One defect line of an AQL inspection: severity, what it is and how many pieces. Created by QcService only. */
class QcDefect extends Model
{
    public const SEVERITIES = ['critical' => 'Critical', 'major' => 'Major', 'minor' => 'Minor'];

    protected $fillable = ['severity', 'description', 'quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(QcInspection::class, 'qc_inspection_id');
    }
}

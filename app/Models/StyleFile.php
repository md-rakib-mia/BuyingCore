<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A tech pack, artwork or spec file of a style. Created by TechPackService only. */
class StyleFile extends Model
{
    public const KINDS = [
        'techpack' => 'Tech pack',
        'artwork' => 'Artwork / print',
        'spec' => 'Measurement / spec sheet',
        'other' => 'Other',
    ];

    protected $fillable = [];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function style(): BelongsTo
    {
        return $this->belongsTo(Style::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }

    public function sizeText(): string
    {
        return $this->size_bytes >= 1_048_576
            ? number_format($this->size_bytes / 1_048_576, 1).' MB'
            : number_format(max(1, (int) ceil($this->size_bytes / 1024))).' KB';
    }
}

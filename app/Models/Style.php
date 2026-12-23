<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Style extends Model
{
    public const GARMENT_TYPES = [
        't_shirt' => 'T-shirt',
        'polo' => 'Polo shirt',
        'shirt' => 'Shirt',
        'trouser' => 'Trouser',
        'jacket' => 'Jacket',
        'hoodie' => 'Hoodie / sweatshirt',
        'other' => 'Other',
    ];

    protected $fillable = [
        'name', 'garment_type', 'description', 'fabric', 'colors', 'size_range', 'quantity', 'target_price',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'target_price' => 'decimal:2',
        ];
    }

    public function enquiry(): BelongsTo
    {
        return $this->belongsTo(Enquiry::class);
    }

    public function costing(): HasOne
    {
        return $this->hasOne(Costing::class);
    }

    public function bomLines(): HasMany
    {
        return $this->hasMany(StyleBomLine::class)->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(StyleFile::class)->orderBy('id');
    }

    public function samples(): HasMany
    {
        return $this->hasMany(Sample::class)->latest('id');
    }

    public function quotationItems(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function garmentLabel(): string
    {
        return self::GARMENT_TYPES[$this->garment_type] ?? ucfirst((string) $this->garment_type);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A run of identical cartons (carton_from to carton_to) of one style and colour. */
class ExportPackingRow extends Model
{
    protected $fillable = [
        'carton_from', 'carton_to', 'style_no', 'color', 'sizes', 'pcs_per_carton',
        'net_g_per_carton', 'gross_g_per_carton', 'length_cm', 'width_cm', 'height_cm',
    ];

    protected function casts(): array
    {
        return [
            'carton_from' => 'integer', 'carton_to' => 'integer', 'sizes' => 'array', 'pcs_per_carton' => 'integer',
            'net_g_per_carton' => 'integer', 'gross_g_per_carton' => 'integer',
            'length_cm' => 'integer', 'width_cm' => 'integer', 'height_cm' => 'integer',
        ];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(ExportShipment::class, 'export_shipment_id');
    }

    public function cartonCount(): int
    {
        return $this->carton_to - $this->carton_from + 1;
    }

    public function pieces(): int
    {
        return $this->cartonCount() * $this->pcs_per_carton;
    }

    /** "S 5, M 10, L 10, XL 5" or "Assorted" when only a total was given. */
    public function sizeText(): string
    {
        $sizes = (array) $this->sizes;

        return $sizes === [] ? 'Assorted' : collect($sizes)->map(fn ($q, $s) => $s.' '.$q)->implode(', ');
    }
}

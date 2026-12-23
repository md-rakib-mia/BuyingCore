<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExportShipmentLine extends Model
{
    /** line_no and amount are set by ShipmentService. */
    protected $fillable = ['style_no', 'description', 'color', 'hs_code', 'quantity', 'unit_price'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(ExportShipment::class, 'export_shipment_id');
    }
}

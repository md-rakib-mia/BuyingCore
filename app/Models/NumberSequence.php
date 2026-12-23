<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NumberSequence extends Model
{
    public const TYPE_ORDER = 'order';
    public const TYPE_INVOICE = 'invoice';
    public const TYPE_CHALLAN = 'challan';
    public const TYPE_PURCHASE_ORDER = 'purchase_order';
    public const TYPE_ENQUIRY = 'enquiry';
    public const TYPE_QUOTATION = 'quotation';
    public const TYPE_SHIPMENT = 'shipment';
    public const TYPE_EXPORT_INVOICE = 'export_invoice';

    protected $fillable = ['type', 'year', 'last_value'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'last_value' => 'integer',
        ];
    }
}

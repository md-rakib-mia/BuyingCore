<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One export shipment: a commercial invoice and a packing list against an L/C. Amounts are in the L/C currency. */
class ExportShipment extends Model
{
    /** Printable documents: URL key => title. */
    public const DOCUMENTS = [
        'invoice' => 'Commercial Invoice',
        'packing-list' => 'Packing List',
        'exp-data' => 'EXP form data sheet',
        'bl-data' => 'B/L particulars',
    ];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_ISSUED => 'Invoice issued',
        self::STATUS_SHIPPED => 'Shipped',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    public const INCOTERMS = [
        'FOB' => 'FOB: Free on Board',
        'FCA' => 'FCA: Free Carrier',
        'CFR' => 'CFR: Cost and Freight',
        'CIF' => 'CIF: Cost, Insurance and Freight',
    ];

    public const FREIGHT_TERMS = ['prepaid' => 'Freight prepaid', 'collect' => 'Freight collect'];

    /** Largest invoice total in minor units: 99,999,999.99. Keeps every BDT-equivalent calculation inside 64-bit integers. */
    public const MAX_TOTAL_MINOR = 9_999_999_999;

    /** Header fields only. Status, numbers, totals, currency, customer and shipping details are set by ShipmentService. */
    protected $fillable = [
        'order_id', 'invoice_date', 'buyer_po_number', 'exporter_name', 'exporter_address', 'erc_number',
        'consignee_name', 'consignee_address', 'notify_party', 'country_of_destination', 'port_of_loading',
        'port_of_discharge', 'incoterm', 'freight_term', 'exchange_rate', 'freight_amount', 'insurance_amount',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'exp_date' => 'date',
            'bl_date' => 'date',
            'exchange_rate' => 'decimal:4',
            'subtotal' => 'decimal:2',
            'freight_amount' => 'decimal:2',
            'insurance_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function exportLc(): BelongsTo
    {
        return $this->belongsTo(ExportLc::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ExportShipmentLine::class)->orderBy('line_no');
    }

    public function packingRows(): HasMany
    {
        return $this->hasMany(ExportPackingRow::class)->orderBy('row_no');
    }

    public function scopeCounted(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_ISSUED, self::STATUS_SHIPPED]);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isIssued(): bool
    {
        return $this->status === self::STATUS_ISSUED;
    }

    public function isShipped(): bool
    {
        return $this->status === self::STATUS_SHIPPED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'secondary',
            self::STATUS_ISSUED => 'primary',
            self::STATUS_SHIPPED => 'success',
            default => 'dark',
        };
    }

    public function totalQuantity(): int
    {
        return (int) $this->lines->sum('quantity');
    }

    /** Total in BDT using the stored exchange rate, or null when there is no rate (or the currency is already BDT). Half-up, exact integer maths. */
    public function bdtEquivalent(): ?string
    {
        if ($this->currency === 'BDT' || $this->exchange_rate === null) {
            return null;
        }

        $rate = (int) round(((float) $this->exchange_rate) * 10000);

        return Money::fromMinor(intdiv(Money::toMinor((string) $this->total) * $rate + 5000, 10000));
    }

    /**
     * Totals of the packing list, from the rows. CBM is rounded once, from the summed cubic centimetres.
     *
     * @return array{cartons:int, pieces:int, net_g:int, gross_g:int, cbm_milli:int}
     */
    public function packingTotals(): array
    {
        $cartons = $pieces = $net = $gross = $cm3 = 0;

        foreach ($this->packingRows as $row) {
            $n = $row->cartonCount();
            $cartons += $n;
            $pieces += $n * $row->pcs_per_carton;
            $net += $n * $row->net_g_per_carton;
            $gross += $n * $row->gross_g_per_carton;
            $cm3 += $n * $row->length_cm * $row->width_cm * $row->height_cm;
        }

        return ['cartons' => $cartons, 'pieces' => $pieces, 'net_g' => $net, 'gross_g' => $gross, 'cbm_milli' => intdiv($cm3 + 500, 1000)];
    }

    /** "2,250.000" for 2250000 grams. */
    public static function kg(int $grams): string
    {
        return number_format(intdiv($grams, 1000), 0, '.', ',').'.'.str_pad((string) ($grams % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** "18.500" for 18500 thousandths of a cubic metre. */
    public static function cbm(int $milli): string
    {
        return number_format(intdiv($milli, 1000), 0, '.', ',').'.'.str_pad((string) ($milli % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** Things worth a second look that do not block saving. @return list<string> */
    public function warnings(): array
    {
        $out = [];

        if (in_array($this->incoterm, ['FOB', 'FCA'], true) && $this->freight_term === 'prepaid') {
            $out[] = $this->incoterm.' normally means the buyer pays the freight, so "freight prepaid" is unusual. Check with the buyer and the forwarder.';
        }

        if (in_array($this->incoterm, ['CFR', 'CIF'], true) && $this->freight_term === 'collect') {
            $out[] = $this->incoterm.' includes the freight in the price, so "freight collect" is unusual. Check with the buyer and the forwarder.';
        }

        if ($this->currency !== 'BDT' && $this->exchange_rate === null) {
            $out[] = 'No exchange rate is recorded, so the BDT equivalent is not shown.';
        }

        return $out;
    }
}

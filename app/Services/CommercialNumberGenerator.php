<?php

namespace App\Services;

use App\Models\NumberSequence;
use Carbon\CarbonInterface;

/** Shipment numbers (SHP-2026-0001) and export commercial invoice numbers (CI-2026-0001). Separate from the domestic INV- numbers. */
class CommercialNumberGenerator
{
    public function __construct(private readonly SequenceAllocator $sequences)
    {
    }

    public function shipment(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('SHP-%d-%04d', $year, $this->sequences->next(NumberSequence::TYPE_SHIPMENT, $year));
    }

    public function exportInvoice(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('CI-%d-%04d', $year, $this->sequences->next(NumberSequence::TYPE_EXPORT_INVOICE, $year));
    }
}

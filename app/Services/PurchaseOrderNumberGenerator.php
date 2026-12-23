<?php

namespace App\Services;

use App\Models\NumberSequence;
use Carbon\CarbonInterface;

/** Generates purchase order numbers such as PO-2026-0001 (the year restarts the sequence). */
class PurchaseOrderNumberGenerator
{
    public function __construct(private readonly SequenceAllocator $sequences)
    {
    }

    public function next(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('PO-%d-%04d', $year, $this->sequences->next(NumberSequence::TYPE_PURCHASE_ORDER, $year));
    }
}

<?php

namespace App\Services;

use App\Models\NumberSequence;
use Carbon\CarbonInterface;

/** Generates invoice numbers such as INV-2026-0001 (year restarts the sequence). */
class InvoiceNumberGenerator
{
    public function __construct(private readonly SequenceAllocator $sequences)
    {
    }

    public function next(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('INV-%d-%04d', $year, $this->sequences->next(NumberSequence::TYPE_INVOICE, $year));
    }
}

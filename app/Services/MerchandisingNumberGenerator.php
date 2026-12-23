<?php

namespace App\Services;

use App\Models\NumberSequence;
use Carbon\CarbonInterface;

/** Enquiry numbers (ENQ-2026-0001) and quotation numbers (QT-2026-0001). The year restarts each sequence. */
class MerchandisingNumberGenerator
{
    public function __construct(private readonly SequenceAllocator $sequences)
    {
    }

    public function enquiry(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('ENQ-%d-%04d', $year, $this->sequences->next(NumberSequence::TYPE_ENQUIRY, $year));
    }

    public function quotation(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('QT-%d-%04d', $year, $this->sequences->next(NumberSequence::TYPE_QUOTATION, $year));
    }
}

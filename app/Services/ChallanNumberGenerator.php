<?php

namespace App\Services;

use App\Models\NumberSequence;
use Carbon\CarbonInterface;

/** Generates delivery challan numbers such as CH-2026-0001. */
class ChallanNumberGenerator
{
    public function __construct(private readonly SequenceAllocator $sequences)
    {
    }

    public function next(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('CH-%d-%04d', $year, $this->sequences->next(NumberSequence::TYPE_CHALLAN, $year));
    }
}

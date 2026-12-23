<?php

namespace App\Services;

use App\Models\NumberSequence;
use Carbon\CarbonInterface;

/** Generates order numbers such as BC-2026-00001 (year restarts the sequence). */
class OrderNumberGenerator
{
    public function __construct(private readonly SequenceAllocator $sequences)
    {
    }

    public function next(?CarbonInterface $date = null): string
    {
        $year = ($date ?? now())->year;

        return sprintf('BC-%d-%05d', $year, $this->sequences->next(NumberSequence::TYPE_ORDER, $year));
    }
}

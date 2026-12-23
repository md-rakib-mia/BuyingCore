<?php

namespace App\Support;

/**
 * Single sampling plans, NORMAL inspection, GENERAL inspection level II (ANSI/ASQ Z1.4 = ISO 2859-1),
 * for the two AQL values garment buyers use most: 2.5 (usually Major) and 4.0 (usually Minor).
 *
 * Deliberately narrow so every cell can be checked against the standard:
 *  - Only lots of 151 pieces or more. Below that the standard's plans are not covered here; use a plan the
 *    buyer states in writing (the manual QC form).
 *  - Level II, normal severity, single sampling. No tightened/reduced switching, no levels I or III.
 *  - Reject number = accept number + 1 for every plan in this range.
 *  - Where the standard shows an arrow (lots above 35,000 pieces), the plan the arrow points to is used:
 *    AQL 2.5 uses 500 pieces (accept 21), AQL 4.0 uses 315 pieces (accept 21). That is the sample size
 *    printed on the plan, not the code letter's own size.
 *
 * This is a transcription of a published table. Verify it against your own copy of the standard (or the
 * buyer's inspection manual) before relying on it; docs/ASSUMPTIONS.md lists the cells.
 */
final class AqlPlan
{
    public const AQLS = ['2.5', '4.0'];
    public const MIN_LOT = 151;

    /** Highest lot size of each code letter (level II). */
    private const LETTERS = [280 => 'G', 500 => 'H', 1200 => 'J', 3200 => 'K', 10000 => 'L', 35000 => 'M', 150000 => 'N', 500000 => 'P', PHP_INT_MAX => 'Q'];

    /** AQL => letter => [sample size, accept number]. */
    private const PLANS = [
        '2.5' => ['G' => [32, 2], 'H' => [50, 3], 'J' => [80, 5], 'K' => [125, 7], 'L' => [200, 10], 'M' => [315, 14], 'N' => [500, 21], 'P' => [500, 21], 'Q' => [500, 21]],
        '4.0' => ['G' => [32, 3], 'H' => [50, 5], 'J' => [80, 7], 'K' => [125, 10], 'L' => [200, 14], 'M' => [315, 21], 'N' => [315, 21], 'P' => [315, 21], 'Q' => [315, 21]],
    ];

    /** @return array{letter: string, sample: int, accept: int, reject: int}|null null when the lot or the AQL is outside what this class covers */
    public static function for(int $lot, string $aql): ?array
    {
        if ($lot < self::MIN_LOT || ! isset(self::PLANS[$aql])) {
            return null;
        }

        foreach (self::LETTERS as $max => $letter) {
            if ($lot <= $max) {
                [$sample, $accept] = self::PLANS[$aql][$letter];

                return ['letter' => $letter, 'sample' => $sample, 'accept' => $accept, 'reject' => $accept + 1];
            }
        }

        return null;
    }

    /** @return array<string, array<string, array{0:int,1:int}>> */
    public static function table(): array
    {
        return self::PLANS;
    }

    /** @return array<int, string> highest lot size => letter */
    public static function letters(): array
    {
        return self::LETTERS;
    }
}

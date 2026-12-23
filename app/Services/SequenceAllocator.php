<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hands out the next value of a per-type, per-year counter stored in
 * number_sequences.
 *
 * The counter is advanced with a single atomic UPDATE (last_value = last_value + 1).
 * That statement takes an exclusive row lock which is held until the OUTERMOST
 * transaction commits, so two requests can never receive the same value. The unique
 * index on (type, year) and on the final order/invoice/challan number columns is the
 * last line of defence.
 *
 * Limitations:
 * - Numbers are unique, not gapless: a rolled-back transaction consumes its number.
 * - The first allocation of a new year inserts the row. Rows for the current and next
 *   year are pre-created by SequenceSeeder, so this path is rare; if two requests do
 *   race on it, one may hit a deadlock error and must be retried by the caller
 *   (OrderService::place() already uses DB::transaction with 3 attempts).
 */
class SequenceAllocator
{
    public function next(string $type, int $year): int
    {
        return DB::transaction(function () use ($type, $year) {
            if ($this->increment($type, $year) === 0) {
                try {
                    DB::table('number_sequences')->insert([
                        'type' => $type,
                        'year' => $year,
                        'last_value' => 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return 1;
                } catch (UniqueConstraintViolationException) {
                    // Another request created the row first: advance it instead.
                    if ($this->increment($type, $year) === 0) {
                        throw new RuntimeException("Could not allocate a {$type} number for {$year}.");
                    }
                }
            }

            return (int) DB::table('number_sequences')
                ->where('type', $type)
                ->where('year', $year)
                ->lockForUpdate()
                ->value('last_value');
        });
    }

    private function increment(string $type, int $year): int
    {
        return DB::table('number_sequences')
            ->where('type', $type)
            ->where('year', $year)
            ->increment('last_value', 1, ['updated_at' => now()]);
    }
}

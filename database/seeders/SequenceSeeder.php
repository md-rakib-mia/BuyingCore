<?php

namespace Database\Seeders;

use App\Models\NumberSequence;
use Illuminate\Database\Seeder;

class SequenceSeeder extends Seeder
{
    /**
     * Pre-creates counter rows for this year and next year so that allocating a
     * number normally only updates an existing row. Existing counters are never reset.
     */
    public function run(): void
    {
        $types = [NumberSequence::TYPE_ORDER, NumberSequence::TYPE_INVOICE, NumberSequence::TYPE_CHALLAN, NumberSequence::TYPE_PURCHASE_ORDER,
            NumberSequence::TYPE_ENQUIRY, NumberSequence::TYPE_QUOTATION, NumberSequence::TYPE_SHIPMENT, NumberSequence::TYPE_EXPORT_INVOICE];

        foreach ([now()->year, now()->year + 1] as $year) {
            foreach ($types as $type) {
                NumberSequence::firstOrCreate(['type' => $type, 'year' => $year], ['last_value' => 0]);
            }
        }
    }
}

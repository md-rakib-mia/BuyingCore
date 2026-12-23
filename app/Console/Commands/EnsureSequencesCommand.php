<?php

namespace App\Console\Commands;

use Database\Seeders\SequenceSeeder;
use Illuminate\Console\Command;

class EnsureSequencesCommand extends Command
{
    protected $signature = 'buyingcore:ensure-sequences';

    protected $description = 'Create order/invoice/challan counters for this year and next (never resets existing counters)';

    public function handle(): int
    {
        (new SequenceSeeder)->run();

        $this->info('Number sequences exist for '.now()->year.' and '.(now()->year + 1).'.');

        return self::SUCCESS;
    }
}

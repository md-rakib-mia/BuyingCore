<?php

namespace App\Console\Commands;

use App\Services\TaAlertService;
use Illuminate\Console\Command;

class TaAlertsCommand extends Command
{
    protected $signature = 'buyingcore:ta-alerts';

    protected $description = 'Email each team member a digest of their overdue and due-soon Time & Action milestones';

    public function handle(TaAlertService $alerts): int
    {
        $r = $alerts->run();

        $this->info("{$r['milestones']} milestone(s) reported to {$r['recipients']} person(s).".($r['failed'] > 0 ? " {$r['failed']} email(s) failed and will be retried tomorrow." : ''));

        return $r['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}

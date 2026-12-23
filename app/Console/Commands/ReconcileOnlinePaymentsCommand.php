<?php

namespace App\Console\Commands;

use App\Services\OnlinePaymentService;
use Illuminate\Console\Command;

class ReconcileOnlinePaymentsCommand extends Command
{
    protected $signature = 'buyingcore:reconcile-online-payments';

    protected $description = 'Look up online payment attempts that never received a callback, and settle, expire or flag them';

    public function handle(OnlinePaymentService $payments): int
    {
        $r = $payments->reconcilePending();
        $this->info("Checked {$r['checked']}, settled {$r['settled']}, expired {$r['expired']}, sent to review {$r['review']}.");

        return self::SUCCESS;
    }
}

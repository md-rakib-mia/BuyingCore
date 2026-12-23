<?php

namespace App\Console\Commands;

use App\Services\InvoiceService;
use Illuminate\Console\Command;

class ReconcileInvoicesCommand extends Command
{
    protected $signature = 'buyingcore:reconcile-invoices';

    protected $description = 'Recompute paid amounts and payment status of issued invoices from their payments';

    public function handle(InvoiceService $invoices): int
    {
        $fixed = $invoices->reconcileAll();

        $this->info($fixed === 0 ? 'All invoices were already consistent.' : "Corrected {$fixed} invoice(s).");

        return self::SUCCESS;
    }
}

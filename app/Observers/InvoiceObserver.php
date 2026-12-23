<?php

namespace App\Observers;

use App\Models\Invoice;
use App\Services\Notifier;
use Illuminate\Support\Facades\DB;

/** Notifies the customer when a draft invoice becomes issued (after the transaction commits). */
class InvoiceObserver
{
    public function updated(Invoice $invoice): void
    {
        if (
            ! $invoice->wasChanged('status')
            || $invoice->status !== Invoice::STATUS_ISSUED
            || $invoice->getOriginal('status') !== Invoice::STATUS_DRAFT
        ) {
            return;
        }

        $invoiceId = $invoice->getKey();

        DB::afterCommit(function () use ($invoiceId): void {
            $fresh = Invoice::query()->with('customer')->find($invoiceId);

            if ($fresh !== null) {
                app(Notifier::class)->invoiceIssued($fresh);
            }
        });
    }
}

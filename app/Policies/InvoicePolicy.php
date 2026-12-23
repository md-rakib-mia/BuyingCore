<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Policies\Concerns\Ownership;

class InvoicePolicy
{
    use Ownership;

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('invoices');
    }

    /** Customers see only their own invoices, and never drafts. Also covers the PDF download. */
    public function view(User $user, Invoice $invoice): bool
    {
        if ($user->hasPermission('invoices')) {
            return true;
        }

        return $this->ownsAsCustomer($user, $invoice->customer_id) && ! $invoice->isDraft();
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('invoices');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('invoices') && $invoice->isDraft();
    }

    public function issue(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('invoices') && $invoice->isDraft();
    }

    public function cancel(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('invoices') && ! $invoice->isCancelled();
    }

    public function email(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('invoices') && ! $invoice->isDraft();
    }

    /** Recording a payment needs the payments permission, not just invoices. */
    public function recordPayment(User $user, Invoice $invoice): bool
    {
        return $user->hasPermission('payments') && $invoice->isIssued();
    }
}

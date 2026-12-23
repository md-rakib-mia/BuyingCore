<?php

namespace App\Services;

use App\Mail\InvoiceMail;
use App\Mail\OtpMail;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Quotation;
use App\Models\User;
use App\Notifications\InvoiceIssuedNotification;
use App\Notifications\OrderPlacedNotification;
use App\Notifications\OrderStatusNotification;
use App\Notifications\QuotationSentNotification;
use App\Support\MailOutcome;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * The only place that sends customer email. Mail problems are caught and logged: a broken SMTP
 * server must never turn a successful order, payment or status change into a 500 page.
 *
 * Return values are honest (see MailOutcome): "Sent" means the mail transport accepted the message,
 * "Queued" means a job was created, and nothing here ever claims delivery.
 */
class Notifier
{
    /** Plain OTP code by email. Always synchronous and never queued (see OtpMail). */
    public function sendOtp(User $user, string $code): MailOutcome
    {
        try {
            Mail::to($user->email)->send(new OtpMail($user->name, $code, (int) config('buyingcore.otp.expiry_minutes')));

            return MailOutcome::Sent;
        } catch (Throwable $e) {
            $this->logFailure('otp', $user, $e);

            return MailOutcome::Failed;
        }
    }

    public function orderPlaced(Order $order): MailOutcome
    {
        return $this->notifyCustomer($order->customer, OrderPlacedNotification::for($order), 'order_placed');
    }

    public function orderStatusChanged(Order $order, string $fromStatus): MailOutcome
    {
        $this->sms($order->customer, 'order_status', 'BuyingCore: order '.$order->order_number.' is now '.$order->statusLabel().'.');

        return $this->notifyCustomer($order->customer, OrderStatusNotification::for($order, $fromStatus), 'order_status');
    }

    public function invoiceIssued(Invoice $invoice): MailOutcome
    {
        $this->sms($invoice->customer, 'invoice_issued', 'BuyingCore: invoice '.$invoice->invoice_number.' has been issued. Sign in to view it.');

        return $this->notifyCustomer($invoice->customer, InvoiceIssuedNotification::for($invoice), 'invoice_issued');
    }

    public function quotationSent(Quotation $quotation): MailOutcome
    {
        return $this->notifyCustomer($quotation->customer, QuotationSentNotification::for($quotation), 'quotation_sent');
    }

    /** Admin action: email the invoice PDF as an attachment, synchronously so the admin sees the real outcome. */
    public function emailInvoice(Invoice $invoice, string $pdfBytes): MailOutcome
    {
        $customer = $invoice->customer;

        if (! $this->canEmail($customer)) {
            return MailOutcome::Skipped;
        }

        try {
            Mail::to($customer->email)->send(InvoiceMail::forInvoice($invoice, $pdfBytes));

            return MailOutcome::Sent;
        } catch (Throwable $e) {
            $this->logFailure('invoice_mail', $customer, $e);

            return MailOutcome::Failed;
        }
    }

    private function notifyCustomer(?User $customer, object $notification, string $kind): MailOutcome
    {
        if (! $this->canEmail($customer)) {
            return MailOutcome::Skipped;
        }

        try {
            $customer->notify($notification);

            return config('queue.default') === 'sync' ? MailOutcome::Sent : MailOutcome::Queued;
        } catch (Throwable $e) {
            $this->logFailure($kind, $customer, $e);

            return MailOutcome::Failed;
        }
    }

    /** SMS is extra and never throws: the email path and the business action go on whatever happens here. */
    private function sms(?User $customer, string $kind, string $text): void
    {
        if ($customer === null) {
            return;
        }

        try {
            app(SmsService::class)->send($customer, $kind, $text);
        } catch (Throwable $e) {
            Log::warning('SMS step failed', ['kind' => $kind, 'user_id' => $customer->getKey(), 'error' => $e::class]);
        }
    }

    private function canEmail(?User $user): bool
    {
        return $user !== null
            && $user->isCustomer()
            && $user->is_active
            && $user->email_verified_at !== null
            && filled($user->email);
    }

    /** Logs the class of the error and the user id only: no addresses, codes or message bodies. */
    private function logFailure(string $kind, User $user, Throwable $e): void
    {
        Log::warning('Email could not be sent', [
            'kind' => $kind,
            'user_id' => $user->getKey(),
            'error' => $e::class,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GatewayPayment;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Gateways\GatewayRegistry;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Online invoice payment workflow (SSLCommerz, aamarPay).
 *
 * Security invariants:
 *  - Never trust browser redirects or raw webhook payloads; every settlement is backed by
 *    server-to-server verification against the gateway using exact tran_id, currency & amount checks.
 *  - Unverified fail/cancel redirects cannot permanently block a subsequent verified PAID IPN,
 *    preventing spoofed-cancel DoS and lost-money race conditions.
 *  - Only PAID and REVIEW are terminal settlement states; duplicate callbacks are strictly idempotent.
 */
class OnlinePaymentService
{
    /** How long an open attempt blocks creating a second attempt on the same invoice. */
    public const OPEN_ATTEMPT_MINUTES = 10;

    public const RECONCILE_AFTER_MINUTES = 10;
    public const RECONCILE_MAX_CHECKS = 8;
    public const EXPIRE_AFTER_HOURS = 24;

    public function __construct(
        private readonly GatewayRegistry $gateways,
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
    ) {
    }

    public function enabled(): bool
    {
        return $this->gateways->active()->enabled();
    }

    /**
     * Reconcile pending attempts that never received a success page or IPN.
     * Protected by an atomic cache lock so overlapping cron workers cannot double-query gateways.
     *
     * @return array{checked: int, settled: int, expired: int, review: int}
     */
    public function reconcilePending(int $limit = 50): array
    {
        $out = ['checked' => 0, 'settled' => 0, 'expired' => 0, 'review' => 0];

        if (! $this->enabled()) {
            return $out;
        }

        $lock = Cache::lock('buyingcore:payments:reconcile', 300);
        if (! $lock->get()) {
            return $out;
        }

        try {
            $due = GatewayPayment::query()
                ->where('status', GatewayPayment::INITIATED)
                ->where('created_at', '<=', now()->subMinutes(self::RECONCILE_AFTER_MINUTES))
                ->orderBy('id')
                ->limit(500)
                ->get()
                ->filter(function (GatewayPayment $gp): bool {
                    $wait = min(self::RECONCILE_AFTER_MINUTES * (2 ** $gp->reconcile_checks), 120);

                    return $gp->last_checked_at === null || $gp->last_checked_at->lte(now()->subMinutes($wait));
                })
                ->take($limit);

            foreach ($due as $gp) {
                // Atomic conditional increment ensures we never touch an attempt settled concurrently.
                $claimed = DB::table('gateway_payments')
                    ->where('id', $gp->id)
                    ->where('status', GatewayPayment::INITIATED)
                    ->update([
                        'reconcile_checks' => DB::raw('reconcile_checks + 1'),
                        'last_checked_at' => now(),
                    ]);

                if ($claimed !== 1) {
                    continue;
                }

                $out['checked']++;
                $gp->refresh();

                try {
                    $found = $this->gateways->for($gp->provider)->lookup($gp);
                } catch (Throwable $e) {
                    Log::warning('Online payment lookup failed', ['gateway_payment_id' => $gp->id, 'error' => $e::class]);
                    $found = null;
                }

                if ($found === null) {
                    if ($gp->reconcile_checks >= self::RECONCILE_MAX_CHECKS) {
                        $this->park(
                            $gp,
                            'The gateway could not be asked '.$gp->reconcile_checks.' times. Check this transaction in the '.$this->gateways->for($gp->provider)->label().' panel.'
                        );
                        $out['review']++;
                    }
                    continue;
                }

                if ($found['reference'] !== null) {
                    $updated = $this->settleWith($gp, $found['reference']);
                    if ($updated->status === GatewayPayment::PAID) {
                        $out['settled']++;
                    } elseif ($updated->status === GatewayPayment::REVIEW) {
                        $out['review']++;
                    }
                    continue;
                }

                if ($gp->created_at->lte(now()->subHours(self::EXPIRE_AFTER_HOURS))) {
                    DB::transaction(function () use ($gp, &$out): void {
                        $locked = GatewayPayment::query()->whereKey($gp->id)->lockForUpdate()->firstOrFail();
                        if ($locked->status === GatewayPayment::INITIATED) {
                            $locked->forceFill([
                                'status' => GatewayPayment::FAILED,
                                'note' => 'Expired: the gateway holds no payment for this attempt.',
                                'completed_at' => now(),
                            ])->save();
                            $out['expired']++;
                        }
                    });
                }
            }
        } finally {
            $lock->release();
        }

        return $out;
    }

    public function canOffer(Invoice $invoice): bool
    {
        if (! $this->enabled() || ! $invoice->isIssued()) {
            return false;
        }

        if (app()->isProduction() && $this->gateways->active()->isSandbox()) {
            return false;
        }

        $balance = $invoice->balance();

        return Money::compare($balance, (string) config('gateway.limits.min_amount')) >= 0
            && Money::compare($balance, (string) config('gateway.limits.max_amount')) <= 0;
    }

    /**
     * Start a new online payment session for the full invoice balance.
     *
     * @throws ValidationException
     * @throws RuntimeException
     */
    public function start(Invoice $invoice, User $customer): string
    {
        /** @var array{0: GatewayPayment, 1: Invoice} $started */
        $started = DB::transaction(function () use ($invoice, $customer): array {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->customer_id !== $customer->id || ! $customer->isCustomer() || ! $customer->is_active) {
                abort(404);
            }

            if (! $this->canOffer($locked)) {
                throw ValidationException::withMessages([
                    'invoice' => 'This invoice cannot be paid online. Use another payment method or contact us.',
                ]);
            }

            $open = GatewayPayment::query()
                ->where('invoice_id', $locked->id)
                ->where('status', GatewayPayment::INITIATED)
                ->where('created_at', '>=', now()->subMinutes(self::OPEN_ATTEMPT_MINUTES))
                ->exists();

            if ($open) {
                throw ValidationException::withMessages([
                    'invoice' => 'A payment for this invoice was started a moment ago. If you already paid, wait a few minutes and refresh; otherwise try again in '.self::OPEN_ATTEMPT_MINUTES.' minutes.',
                ]);
            }

            $gp = new GatewayPayment;
            $gp->forceFill([
                'invoice_id' => $locked->id,
                'user_id' => $customer->id,
                'tran_id' => 'BC'.now()->format('ymd').strtoupper(bin2hex(random_bytes(10))),
                'amount' => $locked->balance(),
                'status' => GatewayPayment::INITIATED,
                'provider' => $this->gateways->active()->key(),
            ])->save();

            $this->audit->log('payment.online_started', $locked, [
                'invoice_number' => $locked->invoice_number,
                'amount' => $gp->amount,
            ], $customer);

            return [$gp, $locked];
        });

        [$gp, $lockedInvoice] = $started;

        try {
            return $this->gateways->for($gp->provider)->startSession($gp, $lockedInvoice, $customer);
        } catch (Throwable $e) {
            // Conditional update avoids overwriting a status if the gateway somehow already notified us.
            GatewayPayment::query()
                ->whereKey($gp->id)
                ->where('status', GatewayPayment::INITIATED)
                ->update([
                    'status' => GatewayPayment::FAILED,
                    'note' => 'Could not open a gateway session.',
                    'completed_at' => now(),
                ]);

            Log::warning('Online payment session failed', ['gateway_payment_id' => $gp->id, 'error' => $e::class]);

            throw new RuntimeException('The payment service is not available right now. Please try again later or use another method.');
        }
    }

    /**
     * Handle a gateway redirect (success, fail, cancel) or server-to-server IPN.
     *
     * @param  array<string, mixed>  $post
     */
    public function handleCallback(string $kind, array $post, ?string $expectedProvider = null): ?GatewayPayment
    {
        $tranId = is_string($post['tran_id'] ?? null) ? trim($post['tran_id']) : '';
        if ($tranId === '') {
            return null;
        }

        $gp = GatewayPayment::query()->where('tran_id', $tranId)->first();
        if ($gp === null) {
            return null;
        }

        // Enforce strict route-to-provider binding so one provider endpoint cannot manipulate another's attempts.
        if ($expectedProvider !== null && $gp->provider !== $expectedProvider) {
            Log::warning('Payment callback provider mismatch', [
                'gateway_payment_id' => $gp->id,
                'expected' => $expectedProvider,
                'actual' => $gp->provider,
            ]);

            return null;
        }

        // Only PAID and REVIEW are strictly terminal. A previously soft-failed/cancelled attempt may still
        // settle if a genuine gateway-verified success/IPN arrives with a valid verification reference.
        if ($this->isTerminalSettlement($gp)) {
            return $gp;
        }

        $gateway = $this->gateways->for($gp->provider);
        $reference = $gateway->reference($kind, $post);

        if ($reference === null) {
            if ($gp->status === GatewayPayment::INITIATED) {
                $label = $kind === 'cancel' ? GatewayPayment::CANCELLED : GatewayPayment::FAILED;
                DB::transaction(function () use ($gp, $label): void {
                    $locked = GatewayPayment::query()->whereKey($gp->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status === GatewayPayment::INITIATED) {
                        $locked->forceFill([
                            'status' => $label,
                            'completed_at' => now(),
                        ])->save();
                    }
                });
            }

            return $gp->fresh();
        }

        return $this->settleWith($gp, $reference);
    }

    private function park(GatewayPayment $gp, string $note): void
    {
        DB::transaction(function () use ($gp, $note): void {
            $locked = GatewayPayment::query()->whereKey($gp->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === GatewayPayment::INITIATED) {
                $locked->forceFill([
                    'status' => GatewayPayment::REVIEW,
                    'note' => mb_substr($note, 0, 255),
                    'completed_at' => now(),
                ])->save();

                $this->audit->log('payment.online_review', $locked, [
                    'gateway_payment_id' => $locked->id,
                    'reason' => 'gateway unreachable',
                ], null);
            }
        });
    }

    /** Perform server-to-server gateway verification outside any DB transaction, then settle atomically. */
    private function settleWith(GatewayPayment $gp, string $reference): GatewayPayment
    {
        try {
            $reply = $this->gateways->for($gp->provider)->verify($gp, $reference);
        } catch (Throwable $e) {
            Log::warning('Online payment validation call failed', ['gateway_payment_id' => $gp->id, 'error' => $e::class]);
            $reply = null;
        }

        return $this->settle($gp, $reply);
    }

    /** @param  array<string, mixed>|null  $reply */
    private function settle(GatewayPayment $gp, ?array $reply): GatewayPayment
    {
        return DB::transaction(function () use ($gp, $reply): GatewayPayment {
            $locked = GatewayPayment::query()->whereKey($gp->id)->lockForUpdate()->firstOrFail();

            if ($this->isTerminalSettlement($locked)) {
                return $locked;
            }

            if ($reply === null) {
                return $locked;
            }

            $status = (string) ($reply['status'] ?? '');
            $valId = (string) ($reply['val_id'] ?? '');

            if (in_array($status, ['NOT_FOUND', 'PENDING'], true)) {
                return $locked;
            }

            if (! in_array($status, ['VALID', 'VALIDATED'], true)) {
                if ($locked->status === GatewayPayment::INITIATED) {
                    $locked->forceFill([
                        'status' => GatewayPayment::FAILED,
                        'val_id' => mb_substr($valId, 0, 80),
                        'note' => 'The gateway did not confirm a payment ('.mb_substr($status, 0, 30).').',
                        'completed_at' => now(),
                    ])->save();
                }

                return $locked;
            }

            $problem = $this->mismatch($locked, $reply);
            $risk = isset($reply['risk_level']) ? (int) $reply['risk_level'] : null;

            $locked->forceFill([
                'val_id' => mb_substr($valId, 0, 80),
                'card_type' => isset($reply['card_type']) ? mb_substr((string) $reply['card_type'], 0, 60) : null,
                'risk_level' => $risk,
            ]);

            if ($problem === null && $risk === 1) {
                $problem = 'The gateway flagged this payment as high risk.';
            }

            if ($problem !== null) {
                $locked->forceFill([
                    'status' => GatewayPayment::REVIEW,
                    'note' => mb_substr($problem, 0, 255),
                    'completed_at' => now(),
                ])->save();

                $this->audit->log('payment.online_review', $locked, [
                    'gateway_payment_id' => $locked->id,
                    'reason' => $problem,
                ], null);

                return $locked;
            }

            $invoice = $locked->invoice;
            $customer = User::query()->find($locked->user_id);

            if ($invoice === null || $customer === null) {
                $locked->forceFill([
                    'status' => GatewayPayment::REVIEW,
                    'note' => 'Payment confirmed by gateway, but linked invoice or customer record was not found.',
                    'completed_at' => now(),
                ])->save();

                $this->audit->log('payment.online_review', $locked, [
                    'gateway_payment_id' => $locked->id,
                    'reason' => 'missing invoice or customer',
                ], null);

                return $locked;
            }

            try {
                $payment = $this->invoices->recordPayment($invoice, [
                    'amount' => (string) $locked->amount,
                    'method' => 'online',
                    'payment_date' => today()->toDateString(),
                    'reference_number' => $locked->tran_id,
                    'notes' => 'Paid online through '.$this->gateways->for($locked->provider)->label().'.',
                ], $customer, true);
            } catch (ValidationException $e) {
                $locked->forceFill([
                    'status' => GatewayPayment::REVIEW,
                    'note' => 'Money was taken but the invoice could not accept it: '.mb_substr(implode(' ', collect($e->errors())->flatten()->all()), 0, 180),
                    'completed_at' => now(),
                ])->save();

                $this->audit->log('payment.online_review', $locked, [
                    'gateway_payment_id' => $locked->id,
                    'reason' => 'invoice could not accept the payment',
                ], null);

                return $locked;
            }

            $locked->forceFill([
                'status' => GatewayPayment::PAID,
                'payment_id' => $payment->id,
                'completed_at' => now(),
            ])->save();

            return $locked;
        });
    }

    private function isTerminalSettlement(GatewayPayment $gp): bool
    {
        return in_array($gp->status, [GatewayPayment::PAID, GatewayPayment::REVIEW], true);
    }

    /**
     * Exact comparison against our local attempt record.
     *
     * @param  array<string, mixed>  $reply
     */
    private function mismatch(GatewayPayment $gp, array $reply): ?string
    {
        if (($reply['tran_id'] ?? null) !== $gp->tran_id) {
            return 'The gateway reply is for a different transaction.';
        }

        $expectedCurrency = strtoupper((string) config('gateway.currency', 'BDT'));
        if (strtoupper((string) ($reply['currency_type'] ?? '')) !== $expectedCurrency) {
            return "The payment was not made in {$expectedCurrency}.";
        }

        $sent = $reply['currency_amount'] ?? $reply['amount'] ?? null;
        if (! Money::isValidInput((string) $sent) || Money::compare(Money::normalize((string) $sent), (string) $gp->amount) !== 0) {
            return 'The amount paid does not match the amount requested.';
        }

        return null;
    }
}
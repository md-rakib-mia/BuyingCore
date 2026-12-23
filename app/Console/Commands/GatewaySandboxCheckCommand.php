<?php

namespace App\Console\Commands;

use App\Models\GatewayPayment;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Gateways\GatewayRegistry;
use Illuminate\Console\Command;
use Throwable;

/**
 * Real calls to a provider's SANDBOX from the machine that runs this command (your server or laptop), with no database
 * writes and no invoice. It exists because the build environment cannot reach the providers, so the integration code has
 * only ever run against fakes. Refuses to run unless the provider is in sandbox mode.
 */
class GatewaySandboxCheckCommand extends Command
{
    protected $signature = 'buyingcore:gateway-sandbox-check {gateway : sslcommerz or aamarpay}
        {--verify= : A transaction id printed by an earlier run: ask the provider about it and show how the system would judge it}';

    protected $description = 'Try a provider\'s sandbox for real (no database writes): open a session, then verify a payment';

    public function handle(GatewayRegistry $registry): int
    {
        $key = (string) $this->argument('gateway');

        if (! in_array($key, $registry::keys(), true)) {
            $this->error('Unknown gateway. Use: '.implode(', ', $registry::keys()));

            return self::FAILURE;
        }

        $gateway = $registry->for($key);

        if (! $gateway->enabled()) {
            $this->error("{$gateway->label()} has no credentials in .env. For aamarPay's public sandbox use the test values from its reference page (Sandbox Credentials).");

            return self::FAILURE;
        }

        if (! $gateway->isSandbox()) {
            $this->error('Refusing to run: this provider is in LIVE mode. Set its SANDBOX setting to true for this check.');

            return self::FAILURE;
        }

        $gp = new GatewayPayment;
        $gp->forceFill(['tran_id' => (string) ($this->option('verify') ?: 'BCSBX'.now()->format('ymdHis').strtoupper(bin2hex(random_bytes(3)))), 'amount' => '10.00', 'provider' => $key, 'status' => GatewayPayment::INITIATED]);

        if ($this->option('verify')) {
            return $this->verifyIt($gateway, $gp);
        }

        $this->line("1) Asking {$gateway->label()} about an unknown transaction id (to see what 'not found' looks like)…");
        $this->report($gateway, $gp);

        $invoice = new Invoice;
        $invoice->forceFill(['invoice_number' => 'TEST-0001']);
        $customer = new User;
        $customer->forceFill(['name' => 'Sandbox Tester', 'email' => 'sandbox@example.com', 'phone' => '01700000000']);

        $this->line('2) Opening a 10.00 BDT sandbox payment session…');
        try {
            $url = $gateway->startSession($gp, $invoice, $customer);
        } catch (Throwable $e) {
            $this->error('Could not open a session: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Session opened. Open this address in a browser and pay with the provider's sandbox test method:\n  {$url}");
        $this->line("Then run:  php artisan buyingcore:gateway-sandbox-check {$key} --verify={$gp->tran_id}");
        $this->line('(The return page will not find an invoice: that is expected, nothing was saved.)');

        return self::SUCCESS;
    }

    private function verifyIt($gateway, GatewayPayment $gp): int
    {
        $this->line("Lookup for {$gp->tran_id}:");
        $found = $gateway->lookup($gp);
        $this->line($found === null ? '  provider could not be asked' : '  paid transaction reference: '.($found['reference'] === null ? 'none' : ($found['reference'] === '' ? '(needs none)' : 'present')));

        if ($found === null || $found['reference'] === null) {
            $this->warn('The provider holds no paid transaction for this id (yet).');

            return self::SUCCESS;
        }

        $this->report($gateway, $gp, $found['reference']);

        return self::SUCCESS;
    }

    private function report($gateway, GatewayPayment $gp, string $reference = 'x'): void
    {
        $reply = $gateway->verify($gp, $reference);

        if ($reply === null) {
            $this->warn('  provider could not be asked (network, credentials or an answer in an unexpected shape)');

            return;
        }

        $safe = array_intersect_key($reply, array_flip(['status', 'tran_id', 'currency_type', 'currency_amount', 'amount', 'risk_level', 'card_type']));
        $this->line('  system reads the reply as: '.json_encode($safe));
        $sameId = ($reply['tran_id'] ?? null) === $gp->tran_id;
        $this->line('  transaction id matches ours: '.($sameId ? 'yes' : 'no').'; amount matches 10.00 BDT: '.((strtoupper((string) ($reply['currency_type'] ?? '')) === 'BDT' && (string) ($reply['currency_amount'] ?? '') !== '' && \App\Support\Money::isValidInput((string) $reply['currency_amount']) && \App\Support\Money::compare(\App\Support\Money::normalize((string) $reply['currency_amount']), '10.00') === 0) ? 'yes' : 'no'));
    }
}

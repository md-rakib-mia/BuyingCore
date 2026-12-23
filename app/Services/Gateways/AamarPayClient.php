<?php

namespace App\Services\Gateways;

use App\Models\GatewayPayment;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * aamarPay (https://aamarpay.readme.io). Implemented from its public reference pages; NEVER run against the real
 * sandbox from the build environment (outbound access is blocked there): use `php artisan buyingcore:gateway-sandbox-check aamarpay`.
 *
 * Trust rule: the success/fail POST and the IPN are only triggers. A payment counts only when the Search Transaction API,
 * asked server to server with OUR transaction id, reports status_code 2 and pay_status "Successful" and the transaction id,
 * currency and amount equal our own record.
 */
class AamarPayClient implements PaymentGateway
{
    public function key(): string
    {
        return 'aamarpay';
    }

    public function label(): string
    {
        return 'aamarPay';
    }

    public function enabled(): bool
    {
        return filled(config('gateway.aamarpay.store_id')) && filled(config('gateway.aamarpay.signature_key'));
    }

    public function isSandbox(): bool
    {
        return (bool) config('gateway.aamarpay.sandbox');
    }

    private function host(): string
    {
        return $this->isSandbox() ? 'https://sandbox.aamarpay.com' : 'https://secure.aamarpay.com';
    }

    public function startSession(GatewayPayment $gp, Invoice $invoice, User $customer): string
    {
        $cfg = config('gateway.aamarpay');

        $response = Http::asForm()->timeout((int) $cfg['timeout_seconds'])->post($this->host().'/index.php', [
            'store_id' => $cfg['store_id'],
            'signature_key' => $cfg['signature_key'],
            'tran_id' => $gp->tran_id,
            'amount' => $gp->amount,
            'currency' => 'BDT',
            'desc' => 'Invoice '.$invoice->invoice_number,
            'cus_name' => mb_substr((string) $customer->name, 0, 50),
            'cus_email' => (string) $customer->email,
            'cus_phone' => (string) $customer->phone,
            'cus_add1' => 'Dhaka',
            'cus_city' => 'Dhaka',
            'cus_country' => 'Bangladesh',
            'success_url' => route('payments.aamarpay.success'),
            'fail_url' => route('payments.aamarpay.fail'),
            'cancel_url' => route('payments.aamarpay.cancel'),
            'type' => 'json',
        ]);

        $body = $response->json();

        if (! $response->successful() || ! is_array($body) || ! in_array(strtolower((string) ($body['result'] ?? '')), ['true', '1'], true)) {
            throw new RuntimeException('The payment gateway did not open a session.');
        }

        $url = (string) ($body['payment_url'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        // Only ever send the customer to an https page on aamarPay's own domain.
        if (! str_starts_with($url, 'https://') || ! ($host === 'aamarpay.com' || str_ends_with($host, '.aamarpay.com'))) {
            throw new RuntimeException('The payment gateway returned an unexpected page address.');
        }

        return $url;
    }

    public function reference(string $kind, array $post): ?string
    {
        if ($kind === 'success') {
            return '';   // the success page claims a payment; the Search Transaction call decides
        }

        if ($kind === 'ipn' && (string) ($post['status_code'] ?? '') === '2') {
            return '';
        }

        return null;
    }

    public function verify(GatewayPayment $gp, string $reference): ?array
    {
        $row = $this->search($gp->tran_id);

        if ($row === false) {
            return null;
        }

        if ($row === null) {
            return ['status' => 'NOT_FOUND'];
        }

        $paid = (string) ($row['status_code'] ?? '') === '2' && strtolower((string) ($row['pay_status'] ?? '')) === 'successful';
        $risk = $row['risk_level'] ?? null;

        return [
            'status' => $paid ? 'VALID' : ((string) ($row['status_code'] ?? '') === '0' ? 'PENDING' : 'NOT_PAID:'.mb_substr((string) ($row['status_code'] ?? '?'), 0, 10)),
            'tran_id' => (string) ($row['mer_txnid'] ?? ''),
            'currency_type' => (string) ($row['currency'] ?? ''),
            // amount_bdt is what we compare against: it is the BDT value even if the customer paid in another currency.
            'currency_amount' => (string) ($row['amount_bdt'] ?? $row['amount'] ?? ''),
            'amount' => (string) ($row['amount'] ?? ''),
            // The reference documents no meaning for risk_level beyond "null/Not-Available"; only the explicit value 1 is treated as high risk.
            'risk_level' => is_numeric($risk) ? (int) $risk : null,
            'card_type' => isset($row['payment_type']) ? (string) $row['payment_type'] : null,
            'val_id' => (string) ($row['pg_txnid'] ?? ''),
        ];
    }

    public function lookup(GatewayPayment $gp): ?array
    {
        $row = $this->search($gp->tran_id);

        if ($row === false) {
            return null;
        }

        $paid = $row !== null && (string) ($row['status_code'] ?? '') === '2';

        return ['reference' => $paid ? '' : null];
    }

    /**
     * Search Transaction by our transaction id. Returns false when the service could not be asked (or answered with
     * something unusable), null when it holds no transaction, otherwise the transaction record.
     *
     * @return array<string, mixed>|false|null
     */
    public function search(string $tranId): array|false|null
    {
        $cfg = config('gateway.aamarpay');

        $response = Http::timeout((int) $cfg['timeout_seconds'])->get($this->host().'/api/v1/trxcheck/request.php', [
            'request_id' => $tranId, 'store_id' => $cfg['store_id'], 'signature_key' => $cfg['signature_key'], 'type' => 'json',
        ]);

        $body = $response->json();

        if (! $response->successful() || ! is_array($body)) {
            return false;
        }

        // The reference shows one flat record for a found transaction; an unknown id has no documented shape,
        // so anything without our transaction id in it counts as "not found".
        if (($body['mer_txnid'] ?? null) === $tranId) {
            return $body;
        }

        return null;
    }
}

<?php

namespace App\Services;

use App\Models\GatewayPayment;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The two SSLCommerz calls we use. Nothing here decides whether money was received: that is
 * OnlinePaymentService, from the validation reply only.
 */
class SslCommerzClient implements \App\Services\Gateways\PaymentGateway
{
    public function key(): string
    {
        return 'sslcommerz';
    }

    public function label(): string
    {
        return 'SSLCommerz';
    }

    public function isSandbox(): bool
    {
        return (bool) config('gateway.sslcommerz.sandbox');
    }

    public function reference(string $kind, array $post): ?string
    {
        $valId = is_string($post['val_id'] ?? null) ? trim($post['val_id']) : '';
        $claims = in_array($kind, ['success', 'ipn'], true) && $valId !== '' && ($kind === 'success' || in_array($post['status'] ?? '', ['VALID', 'VALIDATED'], true));

        return $claims ? $valId : null;
    }

    public function verify(GatewayPayment $gp, string $reference): ?array
    {
        $reply = $this->validate($reference);

        if ($reply !== null) {
            $reply['val_id'] = $reference;
        }

        return $reply;
    }

    public function lookup(GatewayPayment $gp): ?array
    {
        $rows = $this->queryByTranId($gp->tran_id);

        if ($rows === null) {
            return null;
        }

        foreach ($rows as $row) {
            if (in_array(strtoupper((string) ($row['status'] ?? '')), ['VALID', 'VALIDATED'], true) && is_string($row['val_id'] ?? null) && trim($row['val_id']) !== '') {
                return ['reference' => trim($row['val_id'])];
            }
        }

        return ['reference' => null];
    }

    public function enabled(): bool
    {
        return filled(config('gateway.sslcommerz.store_id')) && filled(config('gateway.sslcommerz.store_password'));
    }

    private function host(): string
    {
        return config('gateway.sslcommerz.sandbox') ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    /**
     * Opens a payment session and returns the hosted payment page URL.
     *
     * @throws RuntimeException when the gateway refuses or answers with something unusable
     */
    public function startSession(GatewayPayment $gp, Invoice $invoice, User $customer): string
    {
        $cfg = config('gateway.sslcommerz');

        $response = Http::asForm()->timeout((int) $cfg['timeout_seconds'])->post($this->host().'/gwprocess/v4/api.php', [
            'store_id' => $cfg['store_id'],
            'store_passwd' => $cfg['store_password'],
            'total_amount' => $gp->amount,
            'currency' => 'BDT',
            'tran_id' => $gp->tran_id,
            'success_url' => route('payments.sslcommerz.success'),
            'fail_url' => route('payments.sslcommerz.fail'),
            'cancel_url' => route('payments.sslcommerz.cancel'),
            'ipn_url' => route('payments.sslcommerz.ipn'),
            'product_name' => 'Invoice '.$invoice->invoice_number,
            'product_category' => 'Service',
            'product_profile' => 'general',
            'shipping_method' => 'NO',
            'num_of_item' => 1,
            'cus_name' => mb_substr((string) $customer->name, 0, 50),
            'cus_email' => (string) $customer->email,
            'cus_phone' => (string) $customer->phone,
            'cus_add1' => 'Dhaka',
            'cus_city' => 'Dhaka',
            'cus_postcode' => '1000',
            'cus_country' => 'Bangladesh',
        ]);

        $body = $response->json();

        if (! $response->successful() || ! is_array($body) || ($body['status'] ?? '') !== 'SUCCESS') {
            throw new RuntimeException('The payment gateway did not open a session.');
        }

        $url = (string) ($body['GatewayPageURL'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        // Only ever send the customer to an https page on SSLCommerz's own domain.
        if (! str_starts_with($url, 'https://') || ! ($host === 'sslcommerz.com' || str_ends_with($host, '.sslcommerz.com'))) {
            throw new RuntimeException('The payment gateway returned an unexpected page address.');
        }

        return $url;
    }

    /**
     * Asks SSLCommerz whether this val_id is a real, valid payment. Returns the reply fields or null when the call failed.
     *
     * @return array<string, mixed>|null
     */
    public function validate(string $valId): ?array
    {
        $cfg = config('gateway.sslcommerz');

        $response = Http::timeout((int) $cfg['timeout_seconds'])->get($this->host().'/validator/api/validationserverAPI.php', [
            'val_id' => $valId, 'store_id' => $cfg['store_id'], 'store_passwd' => $cfg['store_password'], 'format' => 'json',
        ]);

        $body = $response->json();

        return $response->successful() && is_array($body) ? $body : null;
    }

    /**
     * Asks the gateway which transactions it holds for our transaction id (SSLCommerz "transaction query by tran_id").
     * Returns null when the gateway cannot be reached or answers with something unusable; otherwise the list of
     * transaction records (possibly empty). The answer is only used to find a val_id: the payment itself is still
     * confirmed through validate(), exactly as for a callback.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function queryByTranId(string $tranId): ?array
    {
        $cfg = config('gateway.sslcommerz');

        $response = Http::timeout((int) $cfg['timeout_seconds'])->get($this->host().'/validator/api/merchantTransIDvalidationAPI.php', [
            'tran_id' => $tranId, 'store_id' => $cfg['store_id'], 'store_passwd' => $cfg['store_password'], 'format' => 'json',
        ]);

        $body = $response->json();

        if (! $response->successful() || ! is_array($body) || ! array_key_exists('element', $body) && ! array_key_exists('no_of_trans_found', $body)) {
            return null;
        }

        $rows = is_array($body['element'] ?? null) ? array_values(array_filter($body['element'], 'is_array')) : [];

        return $rows;
    }
}

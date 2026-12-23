<?php

namespace App\Services\Gateways;

use RuntimeException;

/** The configured gateways. PAYMENT_GATEWAY picks the one offered to customers; every provider with attempts stays reachable for callbacks. */
class GatewayRegistry
{
    /** @var array<string, class-string<PaymentGateway>> */
    private const GATEWAYS = ['sslcommerz' => \App\Services\SslCommerzClient::class, 'aamarpay' => AamarPayClient::class];

    public function for(string $key): PaymentGateway
    {
        if (! isset(self::GATEWAYS[$key])) {
            throw new RuntimeException("Unknown payment gateway \"{$key}\".");
        }

        return app(self::GATEWAYS[$key]);
    }

    /** The gateway new payments go through. */
    public function active(): PaymentGateway
    {
        $key = (string) config('gateway.default', 'sslcommerz');

        return $this->for(isset(self::GATEWAYS[$key]) ? $key : 'sslcommerz');
    }

    /** @return array<int, string> */
    public static function keys(): array
    {
        return array_keys(self::GATEWAYS);
    }
}

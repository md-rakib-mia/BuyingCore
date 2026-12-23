<?php

/*
| Online payment of invoices. Two providers can be configured; PAYMENT_GATEWAY chooses the one customers are offered
| (an attempt always stays with the provider it was started on). A provider is off unless its credentials are set.
| Keep SANDBOX=true until the provider has approved your live account. See docs/INTEGRATIONS.md. Never commit these values.
*/
return [
    'default' => env('PAYMENT_GATEWAY', 'sslcommerz'),

    // Limits for one online payment, in BDT (the strictest of the supported providers; each provider may be stricter).
    'limits' => [
        'min_amount' => '10.00',
        'max_amount' => '500000.00',
    ],

    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID', ''),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD', ''),
        'sandbox' => (bool) env('SSLCOMMERZ_SANDBOX', true),
        'timeout_seconds' => (int) env('SSLCOMMERZ_TIMEOUT', 15),
    ],

    'aamarpay' => [
        'store_id' => env('AAMARPAY_STORE_ID', ''),
        'signature_key' => env('AAMARPAY_SIGNATURE_KEY', ''),
        'sandbox' => (bool) env('AAMARPAY_SANDBOX', true),
        'timeout_seconds' => (int) env('AAMARPAY_TIMEOUT', 15),
    ],
];

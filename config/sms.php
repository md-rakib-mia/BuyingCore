<?php

/*
| SMS to customers (order status, invoice issued). Off by default.
|
| driver "log"  : writes nothing but a log line with the customer id (use while testing).
| driver "http" : one HTTP request per message to a gateway you choose. It is a generic form POST (the common
|                 style of Bangladeshi bulk-SMS gateways); the field names are configurable. Nothing here has
|                 been tested against a real provider. See docs/INTEGRATIONS.md.
| Any other value (including empty): SMS is disabled and nothing is sent.
*/
return [
    'driver' => env('SMS_DRIVER', ''),
    'url' => env('SMS_URL', ''),
    'api_key' => env('SMS_API_KEY', ''),
    'sender_id' => env('SMS_SENDER_ID', ''),
    'key_field' => env('SMS_KEY_FIELD', 'api_key'),
    'sender_field' => env('SMS_SENDER_FIELD', 'senderid'),
    'to_field' => env('SMS_TO_FIELD', 'number'),
    'message_field' => env('SMS_MESSAGE_FIELD', 'message'),
    // Optional: text that must appear in the gateway's reply for the send to count as accepted (for example "SMS SUBMITTED").
    'success_match' => env('SMS_SUCCESS_MATCH', ''),
    'timeout_seconds' => (int) env('SMS_TIMEOUT', 8),
    // Cost guard: at most this many SMS per customer per day.
    'daily_limit_per_user' => (int) env('SMS_DAILY_LIMIT', 6),
];

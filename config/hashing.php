<?php

return [

    'driver' => 'bcrypt',

    'bcrypt' => [
        // phpunit.xml lowers this to 4 so the test suite stays fast.
        'rounds' => (int) env('BCRYPT_ROUNDS', 12),
        'verify' => env('HASH_VERIFY', true),
        'limit' => env('BCRYPT_LIMIT'),
    ],

    'rehash_on_login' => true,

];

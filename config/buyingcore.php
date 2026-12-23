<?php

return [

    'name' => 'BuyingCore',

    'currency' => [
        'code' => env('CURRENCY_CODE', 'BDT'),
        'symbol' => env('CURRENCY_SYMBOL', '৳'),
        'scale' => 2,
    ],

    // Fallback only. The editable value lives in the settings table (key: default_moq).
    'default_moq' => (int) env('DEFAULT_MOQ', 100),

    // Amount-in-words style: "international" (Thousand, Million) or "south_asian" (Lakh, Crore).
    'amount_words_system' => env('AMOUNT_WORDS_SYSTEM', 'international'),

    'roles' => ['owner_admin', 'admin', 'staff', 'customer', 'supplier'],

    'privileged_roles' => ['owner_admin', 'admin', 'staff'],

    'courier_options' => ['Pathao', 'Steadfast', 'RedX', 'Own Delivery'],

    'payment_methods' => ['cash', 'bank', 'bkash', 'nagad', 'cheque'],

    // Dedicated HMAC key for the phone-number blind index. Do not reuse APP_KEY.
    'blind_index_key' => env('BLIND_INDEX_KEY'),

    'otp' => [
        'length' => 6,
        'expiry_minutes' => 10,
        'max_attempts' => 5,
        'resend_seconds' => 60,
    ],

    'login' => [
        // Throttle per (identifier + IP). Window-based, so it never locks permanently.
        'max_attempts' => 5,
        // Looser ceiling per account whatever the IP (distributed guessing).
        'account_max_attempts' => 30,
        'decay_seconds' => 900,
    ],

    'two_factor' => [
        // Staff, Admin and Owner Admin accounts must set up an authenticator app. Customers are not affected.
        'required' => (bool) env('REQUIRE_2FA', false),
        // Name shown in the authenticator app.
        'issuer' => env('TWO_FACTOR_ISSUER', 'BuyingCore'),
        'recovery_codes' => 8,
        // The time allowed between a correct password and the code.
        'challenge_minutes' => 10,
        // Wrong codes allowed per account in 15 minutes, from any address.
        'max_failures' => 5,
        'lockout_seconds' => 900,
    ],

    'rate_limits' => [
        'two_factor_per_minute' => 6,
        'order_submit_per_minute' => 5,
        'message_send_per_minute' => 10,
        'tracking_lookup_per_minute' => 20,
        'register_per_hour' => 10,
        'password_reset_per_hour' => 5,
        'otp_verify_per_minute' => 10,
        'otp_resend_per_hour' => 6,
    ],

    'security' => [
        // enforce | report | off. "report" only logs violations in the browser console, useful
        // when a deployment adds third-party scripts. Leave on "enforce" in production.
        'csp' => env('CSP_MODE', 'enforce'),
        // HSTS is sent only over HTTPS. Set to 0 to disable (e.g. while testing a new domain).
        'hsts_max_age' => (int) env('HSTS_MAX_AGE', 31536000),
    ],

    'invoice' => [
        // Percent discounts are rounded half-up to 2 decimals; see docs/ASSUMPTIONS.md.
        'default_due_days' => 15,
    ],

    'reports' => [
        'max_export_range_days' => 366,
    ],

    'maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'admin_bootstrap' => [
        'name' => env('ADMIN_NAME', 'Owner Admin'),
        'email' => env('ADMIN_EMAIL'),
        'username' => env('ADMIN_USERNAME', 'owner'),
        'password' => env('ADMIN_INITIAL_PASSWORD'),
    ],

    // Currencies accepted on commercial (export) documents. The accounting ledger stays in BDT;
    // see docs/ASSUMPTIONS.md. All of these use two decimals (paisa / cents).
    'currencies' => [
        'BDT' => ['name' => 'Bangladesh Taka', 'major' => 'Taka', 'major_one' => 'Taka', 'minor' => 'Paisa', 'minor_one' => 'Paisa'],
        'USD' => ['name' => 'US Dollar', 'major' => 'US Dollars', 'major_one' => 'US Dollar', 'minor' => 'Cents', 'minor_one' => 'Cent'],
        'EUR' => ['name' => 'Euro', 'major' => 'Euros', 'major_one' => 'Euro', 'minor' => 'Cents', 'minor_one' => 'Cent'],
    ],

    'lc' => [
        // Optional cap on the total of Back-to-Back LCs as a percent of the Master LC value.
        // Empty = no percentage cap (the total can still never exceed 100%). Ask your bank which
        // limit applies to you before setting it; this software does not assume one.
        'b2b_max_percent' => env('LC_B2B_MAX_PERCENT') !== null && env('LC_B2B_MAX_PERCENT') !== '' ? (float) env('LC_B2B_MAX_PERCENT') : null,
        // The dashboard warns about LCs whose latest shipment date or expiry is this close.
        'warn_days' => (int) env('LC_WARN_DAYS', 14),
    ],

    'ta' => [
        // Time & Action calendar. The template is worked BACKWARDS from the delivery (ex-factory) date:
        // [milestone name, days before that date]. Staff can edit, add and remove milestones per order.
        // These offsets are a generic garment-buying pattern, not your factory's real lead times:
        // change them here to match, then see docs/ASSUMPTIONS.md.
        'template' => [
            ['Yarn / fabric booking', 45],
            ['Lab dip & fabric approval', 38],
            ['PP sample approval', 32],
            ['Fabric in-house', 24],
            ['Cutting', 18],
            ['Sewing start', 15],
            ['Finishing & packing', 6],
            ['Final inspection', 3],
            ['Ex-factory / dispatch', 0],
        ],
        // A milestone is "due soon" this many days ahead of its planned date.
        'due_soon_days' => (int) env('TA_DUE_SOON_DAYS', 2),
        // Still-overdue milestones are repeated in the digest every N days (first alert is immediate).
        'repeat_days' => (int) env('TA_REPEAT_DAYS', 3),
        'max_milestones_per_order' => 30,
    ],

    'backup' => [
        // Backups hold ALL customer and financial data. They live under storage/app/backups, which the
        // web server must never serve (see docs/BACKUP_RESTORE.md). Copy them off the server too.
        // Empty = storage/app/backups. Only change it to another folder the web server cannot serve.
        'directory' => env('BACKUP_DIRECTORY'),
        'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
        // Never prune below this many files, however old they are.
        'keep_min' => (int) env('BACKUP_KEEP_MIN', 3),
        // Optional second copy on another filesystem disk (for example "s3"); empty = local only.
        'copy_disk' => env('BACKUP_COPY_DISK'),
        // Email this address when a scheduled backup or restore check fails; empty = log only.
        'alert_email' => env('BACKUP_ALERT_EMAIL'),
        // Binaries are looked up on PATH; set full paths if the host keeps them elsewhere.
        'dump_binary' => env('BACKUP_DUMP_BINARY'),
        'mysql_binary' => env('BACKUP_MYSQL_BINARY'),
        'timeout_seconds' => (int) env('BACKUP_TIMEOUT', 3600),
        // Doctor warns when the newest backup is older than this many hours.
        'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 36),
    ],

    'seed_demo_data' => (bool) env('SEED_DEMO_DATA', false),

];

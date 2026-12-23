# BuyingCore: Testing

## Actual verification status (read this first)

The suite was **executed for real** in a build sandbox: PHP 8.3.6, Laravel v12.69.3, PHPUnit 11.5.57,
dompdf 3.1.6, SQLite in memory. The sandbox could not reach Packagist, so the dependencies were fetched from
their GitHub sources; the versions you get from `composer install` may differ slightly.

| Check | Result | Notes |
|---|---|---|
| Full PHPUnit suite (`vendor/bin/phpunit`) | **Passed: 658 tests, 2,996 assertions, 0 failures** (about 20 s) | 114 unit cases (234 assertions) + 437 feature cases (1,971 assertions). Counts include data-provider sets. |
| `php -l` on every PHP file, `node --check` on `public/js/*.js` | Run, clean | Syntax only. |
| `php artisan view:cache` | **Passed**: every Blade view compiles; compiled files lint clean | Caught nothing further after the fixes below. |
| `php artisan route:cache`, `config:cache`, `route:list`, `schedule:list` | **Passed**; `route:list` shows 250 routes | Matches `docs/ROUTES.md`. |
| `php artisan buyingcore:install` (twice), `buyingcore:doctor`, `ensure-sequences`, `purge-otp`, `purge-unverified`, `reconcile-invoices` | **Ran successfully on SQLite** | First run generates keys, second migrates and seeds. |
| Live smoke over HTTP (`php artisan serve`): log in as Owner Admin, forced password change, open 64 admin and 13 customer pages | **No 5xx and no exceptions**; the only 404s were detail pages for records that did not exist in the smoke database | Demo data only. It was a crawl of GET pages, not a full click-through. |
| Full suite, `buyingcore:install` twice, `doctor`, `migrate:rollback` and `migrate` on **MariaDB 10.11.9** (built from source in the sandbox; strict mode, InnoDB, utf8mb4_unicode_ci) | **Passed: 658 tests, 2,996 assertions** | MariaDB is not MySQL 8. Run the same on MySQL 8 before go-live. |
| Migrations and seeders on **MySQL 8** | **Never run** | No MySQL 8 server was available. |
| Live server check (`php artisan serve`, MariaDB, `REQUIRE_2FA=true`) with an independent Python TOTP implementation: forced password change, required 2FA setup, code sign-in, replay and wrong codes refused, recovery code once (21 checks) | **All passed** | Not a browser: no JavaScript or CSS was exercised. |
| Parallel processes against MariaDB (`tests/mysql/concurrency_check.php`): 12 simultaneous orders, 6 simultaneous full payments, 5 simultaneous reversals, 6 simultaneous orders for a stock of 100, 6 simultaneous uses of one 2FA code, 6 of one recovery code, 6 simultaneous "create T&A calendar" clicks, 6 simultaneous "mark done" on one milestone (scenarios A to N; I to L are L/C issue, double issue, Back-to-Back L/C and tech pack uploads) | **Passed in every run** after one fix | First run: simultaneous reversals sometimes ended in a raw unique-key error (the data stayed correct). Fixed by taking row locks before any plain read, plus a friendly message as a fallback. The stock scenario needs the row lock: with the lock removed, 6 and 2 of 6 orders were accepted in two runs (oversold); with it, exactly 1 in every run. `lockForUpdate` is a no-op on SQLite, so the SQLite suite cannot show this. |
| Backup and restore on SQLite and on MariaDB (real `mysqldump` and `mysql` processes), including a database password with `"`, `\`, `#` and a space | **Passed** | Found and fixed: the table comparison listed tables of EVERY database on the server (`getTables()` without a schema), which would have made the check pass falsely; a truncated gzip file was first accepted (`gzread` hides truncation) and is now caught by requiring the stream end marker. |
| T&A concurrency: with the order lock removed and the race window widened, 6 clicks created 6 calendars (54 milestones); with the lock, exactly 1 (9) | **Passed** | Without widening the window the lock-less version also happened to pass once: a quick race may not show up in a single run, so this scenario is proven by the widened mutation, not by the plain run alone. |
| **Real Chromium, responsive:** 304 page views (guest, customer and admin pages) at 320, 375, 768, 1280 px against a running copy with long names/addresses | **Passed after one fix** | Before: 47 page views overflowed sideways (46 at 320 px, 1 at 375 px), all from the admin header that had grown when the Security/2FA link was added. After the fix: 0 of 304. Shows layout only: no flow was clicked through, Chart.js and Bootstrap were served from local copies because the sandbox cannot reach the CDN, and the dashboard chart itself was not rendered. Repeat with `tests/browser/responsive_check.py`. |
| PDF (dompdf) visual check | **Not done** | `DocumentsTest` checks the routes and PDF bytes, not how the page looks. Known: no Bangla shaping, "BDT" instead of ৳. |
| Browser rendering, JavaScript behaviour, responsive layout | **Never run** | No browser was used. |
| Real mail (SMTP) | **Never run** | Tests use the array mailer. |
| Gemini / Anthropic calls | **Never run** | Tests use faked HTTP responses. |
| `composer install` from Packagist with the shipped `composer.json` (including `laravel/tinker`, `laravel/pint`, `nunomaduro/collision`) | **Not run** | The sandbox build omitted those three dev/optional packages. `php artisan test` needs `nunomaduro/collision`. |
| Load / performance, accessibility, penetration test, `composer audit` | **Never run** | |

### What the first real run found (all fixed)

| Finding | Kind |
|---|---|
| `Order::factory()` clashed with the `factory()` relation to the assigned factory (`HasFactory` vs relation), so every invoice factory call failed. Relations on `Order`, `Costing` and `Sample` were renamed `assignedFactory()`. | **Real code bug** |
| `This order was cancelled@if (...)` in `tracking/show.blade.php`: Blade does not compile a directive glued to a word, so the guest tracking page returned HTTP 500. | **Real code bug** (a regression test now covers it) |
| `AccountsService` used `whereBetween` on date columns; with a driver that stores dates with a time part the last day of a period was dropped. Changed to `whereDate`, like the reports. | Robustness fix |
| Tests: a stale in-memory model hid a reconcile test; a "weak password" sample was actually valid; a second `Http::fake()` did not replace the first; confirmation e-mail is sent by the controller, not by `OrderService`; PUT/DELETE on a non-existent expense route is 404, not 405. | Test mistakes, corrected |

## Running the tests

```bash
composer install            # includes phpunit/phpunit ^11.5 and fakerphp/faker
cp .env.example .env        # tests do not read .env values for the DB: phpunit.xml overrides them
php artisan test            # or: vendor/bin/phpunit
php artisan test --filter=MerchandisingTest
php artisan test --testsuite=Unit
```

`phpunit.xml` sets: `APP_ENV=testing`, a fixed test `APP_KEY` and `BLIND_INDEX_KEY`, `BCRYPT_ROUNDS=4`, `DB_CONNECTION=sqlite` with `:memory:`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `MAIL_MAILER=array` (mail is captured, never sent), `QUEUE_CONNECTION=sync`, `ASSISTANT_ENABLED=false`, empty Google Maps key. PHP needs the `pdo_sqlite` extension for the tests. `tests/TestCase.php` uses `RefreshDatabase` and seeds settings and number sequences before each test.

## Test inventory

| File | Test methods | Scope |
|---|---|---|
| `Feature/AccessControlTest` | 19 | Role and permission gates per module (data provider over every permission), owner-only pages, customer isolation (404 vs 403) |
| `Feature/AuthTest` | 19 | Registration, OTP (expiry, attempts, resend), login, throttling, password reset, forced password change |
| `Feature/OrderTest` | 23 | MOQ rule and exact message, order placement, totals, snapshots, cancellation, customer order pages |
| `Feature/WorkflowTest` | 26 | Production, deliveries, status machine, invoices, payments, stock ledger, reconcile |
| `Feature/ProductAdminTest` | 14 | Product and category admin, image validation, stock adjustment |
| `Feature/CommunicationTest` | 24 | Messaging, notifications, follow-up tasks, tracking page privacy |
| `Feature/AssistantTest` | 22 | Tool authorization, fallback, provider fakes, redaction, rate limits |
| `Feature/DocumentsTest` | 6 | Order slip, challan, invoice documents (HTML/PDF routes) |
| `Feature/ExportTest` | 7 | CSV exports and formula-injection protection |
| `Feature/StaffAndSettingsTest` | 17 | Staff management, permissions, settings, audit log |
| `Feature/SecurityHeadersTest` | 10 | CSP nonce, HSTS, cache headers |
| `Feature/PageRenderTest` | 11 | Public pages render |
| `Feature/CommandsTest` | 8 | Artisan commands (`ensure-sequences`, purge, reconcile, doctor) |
| `Feature/PurchaseTest` | 21 | Suppliers, purchase orders, receiving, supplier payments |
| `Feature/QcTest` | 8 | QC inspections and rules |
| `Feature/AccountsTest` | 11 | Expenses (void), accounts summary (cash and accrual) |
| `Feature/MerchandisingTest` | 57 | Enquiries, styles, cost-sheet math, quotations (send, answer, expiry), conversion to order (hidden products, MOQ rollback), samples, factory assignment, buyer isolation, no cost leakage, permissions |
| `Unit/MoneyTest`, `AmountInWordsTest`, `PhoneNumberTest`, `CsvTest`, `CleansInputTest` | 27 (102 with data sets) | Pure logic |

Totals: 303 feature test methods (315 cases with data sets) and 27 unit methods (102 cases).

Counts are `public function test…` occurrences, not a measure of coverage. No code-coverage report has been produced.

## Manual test scenarios (still to be done by a person in a browser, on MySQL)

1. **Customer:** register → receive OTP → verify → log in → browse catalogue → place an order of 99 pieces (expect the MOQ message) → 100 pieces (accepted) → open the slip PDF → cancel while allowed.
2. **Tracking:** open `/track` as a guest with an order number (status only) and as the owner (details).
3. **Production → delivery → invoice:** log production until Ready; create a delivery and move it to Delivered; issue an invoice; record a part payment; confirm payment status, balance and the invoice PDF.
4. **Messaging:** send a message as a customer, reply as staff, check the unread badge and notification.
5. **Staff permissions:** create a staff member with only `orders`; confirm other modules return 403 and the sidebar hides them.
6. **Purchasing:** create a supplier (type material) and a PO; place it; receive part; pay part (needs `accounts`); try to over-receive and over-pay (both refused).
7. **QC and expenses:** record an inspection with a critical defect (cannot be "passed"); record and void an expense; check the accounts summary for the period.
8. **Merchandising:** as a buyer send an enquiry with two styles → as staff open it, add cost sheets (check cost + margin = price) → create and send a quotation → as the buyer accept → as staff convert (needs `merchandising` and `orders`) with a delivery address → confirm the order, the assigned factory and that cost sheets were never visible to the buyer. Repeat with a style quantity below 100 and confirm conversion fails and nothing is created.
9. **Factory:** assign and clear a factory on an order; confirm a material supplier is refused.
10. **Assistant (optional):** with no key confirm keyword answers; with a key confirm a customer cannot get another customer's order.
11. **Scheduler:** run `php artisan schedule:list` and `php artisan buyingcore:doctor`.

## Known limitations

- No browser/UI automation, no accessibility test, no load test.
- The PHPUnit suite uses SQLite by default (set `DB_CONNECTION=mysql` and the `DB_*` variables to run it on MySQL/MariaDB; the database is wiped by the tests). MySQL 8 itself is untested; the concurrency script covers eight scenarios only.
- Time-dependent tests use `today()`; run them away from midnight Asia/Dhaka or year-end (sequence rollover is covered only by `ensure-sequences` tests).
- Mail content is checked through the array mailer only.

## Running the concurrency check on your MySQL 8

It wipes the database it connects to (it refuses names without "test").

```bash
DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=buyingcore_test \
DB_USERNAME=root DB_PASSWORD=secret php tests/mysql/concurrency_check.php
```

Expected: `PASS` for A to H and `ALL CONCURRENCY CHECKS PASSED`.
Also run `vendor/bin/phpunit` with the same variables set.

## Do not run two test processes at once from one checkout

`ProductAdminTest` writes to the shared `storage/framework/testing/disks/public` folder. Two suites running at the same time
(for example against two databases) delete each other's files and fail with "Unable to find a file" or an unexpected file
list. This was observed (6 failures in 16 overlapping runs, all in that test class) and is a test-isolation limit, not a database
problem. Run the suite one process at a time.

On MariaDB the whole suite was run about 30 times one process at a time. 29 runs passed. One run reported a single failure
whose test name was not captured, and it did not repeat in the following 29 runs. Its cause is **unknown**; if a suite
failure ever appears on your server, keep the full output and report it.

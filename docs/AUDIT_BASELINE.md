# Audit baseline (Phase Zero, read-only)

Date: 2026-10-25. Nothing in the application code was changed to produce this file except that `composer.lock` was added (see B-3). Every statement says whether it was executed here or read from the repository.

## 1. Which revision these results belong to
- The delivered archive `BuyingCore-v1.0.0.zip` was unpacked into a clean folder and compared file by file with the working tree (`diff -rq`, excluding vendor/storage/.env): **no differences**, 539 files.
- **Executed on that unpacked copy:** `vendor/bin/phpunit` on SQLite (in memory): **658 tests, 2,996 assertions, 0 failures, 0 skipped, 27.7 s**. So the numbers quoted in the README match this archive, on SQLite.
- **Executed earlier, same code except for the documentation files changed afterwards:** the same 658 tests on MariaDB 10.11.9 (strict mode, InnoDB, utf8mb4_unicode_ci) and the parallel-process script `tests/mysql/concurrency_check.php`, scenarios A to O, all pass. These were run on the working copy before the archive was rebuilt; the MariaDB run was **not repeated on the unpacked archive** in this phase. MariaDB is not MySQL 8; **MySQL 8 has never been run**.

## 2. Environment of these runs (sandbox)
PHP 8.3.6 (the project requires ^8.2), Node 22.22 (not used: there is no `package.json`), Composer present, extensions: pdo_mysql, pdo_sqlite, mbstring, gd, intl, zip, fileinfo, openssl, ctype, xml, curl present; **bcmath not installed** (the project does not use it: money is handled as decimal strings in `App\Support\Money`).
Laravel framework 12.69.3 (locked), dompdf 3.1.6, laravel-dompdf 3.1.2, PHPUnit 11.5. 79 locked packages.

## 3. Reproducibility
| ID | Finding | Evidence |
|---|---|---|
| B-1 | Before this phase **no `composer.lock` was shipped** although `.gitignore` says it is committed. | `ls`; docs/BUILD_STATUS.md line 24 |
| B-2 | A lock file existed only in the test sandbox. It is valid (`composer validate`: valid; `composer audit --locked`: no advisories at the time, which depends on the advisory database being reachable from the sandbox). | executed |
| B-3 | **Action taken:** that lock (generated with PHP 8.3.6, platform requirement `php ^8.2`) was added to the project. It has not been proven by a fresh `composer install` on PHP 8.2, because only PHP 8.3 is available here. | open item V-1 |
| B-4 | No CI workflow (`.github` absent), no static analysis (phpstan/larastan) and no formatter (pint) in `require-dev`. Nothing like that has ever run on this code. | `composer.json`, `vendor/bin` |
| B-5 | No frontend build: Bootstrap 5.3.3 comes from jsDelivr with **no SRI hashes**; the project's own CSS/JS are plain files in `public/`. "Frontend production build" is therefore not applicable. | `resources/views/layouts/*.blade.php` |

## 4. Stack and entry points (read from the repository)
- Laravel 12, PHP ^8.2, MySQL 8 target (MariaDB used for tests), Blade + Bootstrap 5, session authentication, five roles (owner_admin, admin, staff with per-module permissions, customer, supplier), dompdf documents, currency BDT, timezone Asia/Dhaka.
- 30 feature test classes plus 7 unit test classes; 250 routes (docs/ROUTES.md, generated).
- Scheduler (`routes/console.php`): ensure-sequences 00:10, reconcile-invoices 01:00, purge-otp 02:00, purge-unverified weekly, backup 03:15, backup:verify weekly, ta-alerts 08:00. **No scheduled job for pending online payments.**
- Queue: `QUEUE_CONNECTION=sync` is the default in `.env.example`; no worker or supervisor configuration is shipped. SMS and gateway calls therefore run inside web requests.
- `.env.example` has `APP_ENV=production`, `APP_DEBUG=false`, secure session cookie, empty `TRUSTED_PROXIES` (documented open item), placeholders only.

## 5. Known open items carried in from earlier reviews (docs/BUILD_STATUS.md 1j and earlier)
Pending-payment reconciliation; "Needs review" resolution and notification; unencrypted backups and unpruned off-site copies; restore check may start imported events; SMS/gateway synchronous; AQL table unverified against the standard; unlocked reads in AQL/material/factory code; inline styles and hard-coded colours; no dark mode; MySQL 8 never run; real SSLCommerz, SMS gateway, S3 and SMTP never run; `TRUSTED_PROXIES` empty; no SRI; QC not linked to delivery.

## 6. Coverage gaps of everything reviewed so far
Neither independent reviewer read: older controllers and services, upload handling, authentication/OTP/2FA/password reset, most migrations, the assistant, policies. The UI review was static only. **No axe/pa11y run, no keyboard test, no screenshot review of customer or supplier pages has been done.** (Admin pages had automated overflow sweeps at 320 to 1280 px with 0 overflow; that is all.)

## 7. Commands run in this phase
`unzip` + `diff -rq` against the working tree; `vendor/bin/phpunit` on the unpacked copy (SQLite); `composer validate`; `composer audit --locked`; `php -m`; reading `composer.json`, `routes/console.php`, `.env.example`, layouts.

# BuyingCore: A Web-Based ERP Solution for Buying House

Laravel 12 · PHP 8.2+ · MySQL 8 · Blade + Bootstrap 5 · BDT (৳) · Asia/Dhaka

## 1. Project overview

BuyingCore is a web application for a garments buying house. It follows the real workflow: a buyer sends an
enquiry; merchandisers cost each style, run samples and issue a quotation; an accepted quotation becomes an
order; the order is assigned to a factory, followed through production and QC, delivered with a challan,
invoiced and paid. Purchasing, expenses, reports, messaging, an audit log and an optional AI assistant are
included. It was built as a final-year project ("A Web-Based ERP Solution for Buying House").

## 2. Honest status (read this first)

- **Verified:** in a build sandbox (PHP 8.3, Laravel 12.69, SQLite) the complete automated suite passes:
  **658 test cases, 2,996 assertions, 0 failures**. All Blade views compile, `buyingcore:install`, `doctor` and
  the scheduled commands run, and 77 pages loaded over HTTP without a server error.
- **Verified on MariaDB 10.11.9 (not MySQL 8):** the same 658 tests pass, `buyingcore:install`/`doctor`/rollback/re-migrate work, and a parallel-process script ([`tests/mysql/concurrency_check.php`](tests/mysql/concurrency_check.php)) confirmed unique order numbers under 12 parallel orders and exactly-one-wins for parallel payments, payment reversals, T&A actions, issuing export invoices against one L/C, and Back-to-Back L/Cs and tech pack uploads (scenarios A to O).
- **Not verified:** **MySQL 8 itself** (MariaDB differs in places: collation details, JSON, some SQL modes), real-browser behaviour beyond layout (the layout was measured in headless Chromium at four widths; clicking through every flow by hand has not been done), PDF
  appearance, live SMTP, live Gemini/Claude calls, `composer install` from Packagist, cPanel/VPS deployment,
  performance, and a penetration test.
- The first real run found real bugs (all fixed). The parallel run on MariaDB found one more (a raw database error on simultaneous payment reversals), also fixed. Expect a few more in a browser.
- Details: [`docs/BUILD_STATUS.md`](docs/BUILD_STATUS.md) and [`docs/TESTING.md`](docs/TESTING.md).

## 3. Features

**Buyer portal and public site**
- Product catalogue with search, public order tracking (coarse status only for guests).
- Registration with e-mail OTP, login, password reset, profile.
- Bulk orders with a server-enforced minimum order quantity (default 100), order slip (HTML and PDF), order history and timeline, cancel while still "Placed".
- Enquiries with several styles, quotations to accept or reject, invoices and challan PDFs, messages to the team, notifications.
- Optional AI assistant limited to the buyer's own data.

**Staff panel** (each module needs its own permission)
- Orders, factory assignment, bulk status changes, CSV export; production entries; deliveries with challans.
- Invoices (draft, issue, cancel, e-mail, PDF) and append-only payments; follow-up tasks.
- Merchandising: enquiries, styles, internal cost sheets with margin, samples, quotations, one-click conversion to an order.
- Suppliers and purchase orders (receive, pay); QC inspections; expenses and an accounts summary.
- Time & Action calendar per order with overdue alerts; nightly database backup with a weekly restore test.
- Customers, products, categories and stock ledger; messages inbox; reports; audit log.
- Owner Admin only: settings, staff accounts and permissions (including resetting a staff member's two-factor sign-in).

**Safety and integrity:** role and permission checks, ownership scopes (404 for other people's records), encrypted personal data, append-only financial and audit records, exact integer-paisa money arithmetic, CSP with nonce, rate limiting, two-factor sign-in (authenticator app and recovery codes) for all staff accounts.

## 4. Technology stack

PHP 8.2+ · Laravel 12 · MySQL 8 (SQLite for tests) · Blade, Bootstrap 5.3 and Chart.js (from jsDelivr), vanilla JavaScript · session authentication · barryvdh/laravel-dompdf · PHPUnit 11 · optional Gemini or Claude API.

## 5. Requirements

- PHP 8.2 or newer with `openssl`, `mbstring`, `ctype`, `json`, `tokenizer`, `xml`, `dom`, `curl`, `fileinfo`, `gd`, `pdo_mysql` (and `pdo_sqlite` to run the tests).
- Composer 2, MySQL 8, a web server (Apache or Nginx) for production.
- SMTP account for OTP and invoice e-mail.
- SSH or a terminal on the host (no web installer exists). See [`docs/MANUAL_SETUP.md`](docs/MANUAL_SETUP.md).

## 6. Installation

```bash
composer install
cp .env.example .env
# edit .env (section 7), then:
php artisan buyingcore:install      # run 1: generates APP_KEY and BLIND_INDEX_KEY if empty, then asks you to run it again
php artisan buyingcore:install      # run 2: migrates, seeds, links storage, creates the Owner Admin
php artisan buyingcore:doctor       # read-only health check
```

## 7. Environment setup

Edit `.env` (never commit it):

| Setting | Meaning |
|---|---|
| `APP_URL`, `APP_ENV`, `APP_DEBUG` | Production: your https URL, `production`, `false` |
| `DB_*` | MySQL host, database, user and password (use a least-privilege user) |
| `MAIL_*` | SMTP settings. `MAIL_MAILER=log` writes mail, including OTP codes, to the log: development only |
| `BLIND_INDEX_KEY`, `APP_KEY` | Generated by the installer. **Back both up.** Losing them makes encrypted data unreadable |
| `ADMIN_EMAIL`, `ADMIN_USERNAME`, `ADMIN_INITIAL_PASSWORD` | Used once for the Owner Admin (12+ characters, mixed case, a number). The account must change it at first login |
| `GOOGLE_MAPS_API_KEY` | Optional. Without it tracking shows status only |
| `ASSISTANT_*`, `GEMINI_*`, `ANTHROPIC_*` | Optional assistant (section 12) |
| `REQUIRE_2FA` | `true` makes every Staff, Admin and Owner Admin set up an authenticator app at their next sign-in (set in `.env.example`; the code default is `false`). Keep `true` in production |
| `TRUSTED_PROXIES` | Leave empty without a proxy. Behind Nginx, a load balancer or Cloudflare set its address (never `*` on an open network), or all users share one IP in the audit log and the login limits |
| `DEFAULT_MOQ`, `AMOUNT_WORDS_SYSTEM`, `CSP_MODE`, `HSTS_MAX_AGE` | Business and security defaults |
| `SEED_DEMO_DATA` | `true` adds demo customers and orders. Development only |

## 8. Database setup

Create an empty MySQL 8 database and a user that can use only that database, put the details in `.env`, then run `php artisan buyingcore:install` twice as above. Migrations create 37 tables. See [`docs/DATABASE.md`](docs/DATABASE.md). Back up the database and the two keys: [`docs/BACKUP_RECOVERY.md`](docs/BACKUP_RECOVERY.md).

## 9. Initial Owner Admin

The installer creates the Owner Admin from `ADMIN_EMAIL`, `ADMIN_USERNAME` and `ADMIN_INITIAL_PASSWORD`. Sign in at `/login`; you are sent to a password-change page first. The password is never printed. The Owner Admin then creates staff accounts and permissions under *Staff*.

## 10. Running the application

```bash
php artisan serve                   # development only
```

Production uses Apache or Nginx pointing at `public/`, plus one cron entry for the scheduler:

```
* * * * * cd /path/to/buyingcore && php artisan schedule:run >> /dev/null 2>&1
```

Scheduled commands: `ensure-sequences` (next-year number counters), `reconcile-invoices`, `purge-otp`, `purge-unverified`. Test mail with `php artisan buyingcore:test-mail you@example.com`.

## 11. Running the tests

```bash
vendor/bin/phpunit                  # whole suite
php artisan test                    # same, via Laravel (needs nunomaduro/collision from composer.json)
vendor/bin/phpunit --filter MerchandisingTest
```

Tests use in-memory SQLite and a fake mailer; they need the `pdo_sqlite` extension. See [`docs/TESTING.md`](docs/TESTING.md).

## 12. API and service configuration

BuyingCore has **no REST API**; it is a server-rendered application (a few JSON endpoints serve the chat widgets, listed in [`docs/ROUTES.md`](docs/ROUTES.md)).

- **Mail:** set `MAIL_*`; verify with `buyingcore:test-mail`.
- **AI assistant (optional, off by default):** set `ASSISTANT_ENABLED=true`, `ASSISTANT_PROVIDER=gemini` or `anthropic`, plus the matching `*_API_KEY` and `*_MODEL`. It is read-only and falls back to keyword answers without a key. See [`docs/ASSISTANT.md`](docs/ASSISTANT.md). No live call has been tested.
- **Google Maps (optional):** `GOOGLE_MAPS_API_KEY`, restricted by HTTP referrer.

## 13. Deployment overview

Shared hosting (cPanel) needs SSH or a Terminal for `artisan`; a VPS gives full control. Steps, server settings, cron and HTTPS are in [`docs/DEPLOYMENT_CPANEL.md`](docs/DEPLOYMENT_CPANEL.md) and [`docs/DEPLOYMENT_VPS.md`](docs/DEPLOYMENT_VPS.md). Go through [`docs/PRE_LAUNCH_CHECKLIST.md`](docs/PRE_LAUNCH_CHECKLIST.md) before going live. Neither guide has been run on a real host.

## 14. Documentation

| Document | What it covers |
|---|---|
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Layers, request pipeline, domain model, workflows |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Tables, keys, encrypted columns |
| [`docs/ASSUMPTIONS.md`](docs/ASSUMPTIONS.md) | Business rules and decisions where the spec was silent |
| [`docs/SECURITY.md`](docs/SECURITY.md) | Security controls and limits |
| [`docs/ASSISTANT.md`](docs/ASSISTANT.md) | AI assistant design and limits |
| [`docs/TESTING.md`](docs/TESTING.md) | Test results, inventory, manual scenarios |
| [`docs/MANUAL_SETUP.md`](docs/MANUAL_SETUP.md) | Step-by-step manual setup |
| [`docs/DEPLOYMENT_CPANEL.md`](docs/DEPLOYMENT_CPANEL.md) | cPanel deployment |
| [`docs/DEPLOYMENT_VPS.md`](docs/DEPLOYMENT_VPS.md) | VPS deployment |
| [`docs/PRE_LAUNCH_CHECKLIST.md`](docs/PRE_LAUNCH_CHECKLIST.md) | Go-live checklist |
| [`docs/BACKUP_RECOVERY.md`](docs/BACKUP_RECOVERY.md) | Backup and restore |
| [`docs/TROUBLESHOOTING.md`](docs/TROUBLESHOOTING.md) | Common problems |
| [`docs/USER_MANUAL.md`](docs/USER_MANUAL.md) | Buyer guide |
| [`docs/ADMIN_MANUAL.md`](docs/ADMIN_MANUAL.md) | Staff and admin guide |
| [`docs/FUTURE_WORK.md`](docs/FUTURE_WORK.md) | Planned extensions |
| [`docs/ACADEMIC_PROJECT.md`](docs/ACADEMIC_PROJECT.md) | Final-year report source (proposal to references) |
| [`docs/DIAGRAMS.md`](docs/DIAGRAMS.md) | Use case, activity, state, sequence, deployment, ER diagrams |
| [`docs/BACKUP_RESTORE.md`](docs/BACKUP_RESTORE.md) | Built-in backup and restore-check commands |
| [`docs/GO_LIVE_CHECKLIST.md`](docs/GO_LIVE_CHECKLIST.md), [`ROLLBACK.md`](docs/ROLLBACK.md), [`SECURITY_OPERATIONS.md`](docs/SECURITY_OPERATIONS.md) | Go-live plan, rollback, operations |
| [`docs/INTEGRATIONS.md`](docs/INTEGRATIONS.md) | SMS, SSLCommerz online payment, S3 backup copy: setup and what is unverified |
| [`docs/ROUTES.md`](docs/ROUTES.md) | All 250 routes (generated) |
| [`docs/FILES_INDEX.md`](docs/FILES_INDEX.md) | Every file with a one-line purpose (generated) |
| [`docs/BUILD_STATUS.md`](docs/BUILD_STATUS.md) | Final verification report |
| [`docs/screenshots/README.md`](docs/screenshots/README.md) | Screenshot capture list |
| [`CHANGELOG.md`](CHANGELOG.md) | Release notes |

## 15. Known limitations

- Tests ran on SQLite and MariaDB 10.11; MySQL 8 itself, browsers and live external services are unverified (section 2).
- PDFs print "BDT" instead of ৳ and cannot shape Bangla text (dompdf fonts).
- Bootstrap and Chart.js load from the jsDelivr CDN without SRI hashes.
- The terms page is placeholder text.
- Courier names are labels only; no courier, SMS or payment-gateway integration.
- Guest tracking by order number exposes coarse status (rate limited).
- OTP codes appear in the log when `MAIL_MAILER=log`.
- More in [`docs/BUILD_STATUS.md`](docs/BUILD_STATUS.md) and [`docs/FUTURE_WORK.md`](docs/FUTURE_WORK.md).

## 16. Roles

`owner_admin` (everything, including staff and settings) · `admin` (every module except staff and settings) · `staff` (only the modules granted) · `customer` (own data only).

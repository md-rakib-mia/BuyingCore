# Go-live plan for 30 October 2026

Status: **plan; nothing below has been done on the real server yet.** Written 2026-10-27. The release decision stays **CONDITIONAL GO** only if every "Must" item is ticked and recorded; any unticked Must item means the date moves, not the check. Details of each step are in `DEPLOYMENT_VPS.md` or `DEPLOYMENT_CPANEL.md` (whichever hosting you use) and `PRE_LAUNCH_CHECKLIST.md`.

## Launch scope (recommended)
Launch with **online payment OFF** (`SSLCOMMERZ_STORE_ID` empty), **SMS OFF** (`SMS_DRIVER` empty), **AI assistant OFF** unless you tested it, and **off-site backup either encrypted or OFF** (see below). These are off by default. Payments are then recorded by staff, which is the part that was tested the longest. Turn each on later, one at a time, after its own sandbox test.

## 27 Oct (today): decisions and server
- [ ] Hosting chosen (cPanel or VPS), domain, HTTPS certificate. *Must*
- [ ] MySQL 8 database and a **separate** least-privilege user (not root). *Must*
- [ ] Real SMTP account for OTP and password-reset mail. Without mail, customers cannot register or reset passwords. *Must*
- [ ] Decide who is Owner Admin and a second trusted person who knows recovery. *Must*
- [ ] Decide the three visibility rules in `BUILD_STATUS.md` 1k (reports, order-page invoices, assistant). Default if no answer: unchanged.

## 28 Oct: staging rehearsal (a copy of production settings, not production)
- [ ] Install from the zip: `composer install --no-dev --optimize-autoloader` (uses `composer.lock`; first run on PHP 8.2/8.3 as installed on the server), `php artisan buyingcore:install`, `php artisan storage:link`. *Must*
- [ ] Run `php artisan buyingcore:doctor` and clear every WARN that applies (`REQUIRE_2FA=true`, real mail, `public/storage`, backup). *Must*
- [ ] **Run the test suite on the server's MySQL 8** with a separate disposable test database (never the real one): `DB_CONNECTION=mysql DB_DATABASE=<scratch> vendor/bin/phpunit` (needs dev dependencies, so do it on staging, not on production). Record the result. *Must (MySQL 8 has never been run)*
- [ ] `php tests/mysql/concurrency_check.php` on the same scratch database. *Must*
- [ ] Walk one order end to end by hand in a browser on a phone and a laptop: enquiry, quotation, order, production, delivery, QC, invoice, payment, PDF. Compare the numbers with a calculator. *Must*
- [ ] Take a backup, **restore it into a different database**, and open the restored app. *Must*
- [ ] Send a real test mail (`php artisan buyingcore:test-mail you@example.com`) and register a test customer through the OTP e-mail. *Must*
- [ ] Check `https://domain/.env`, `/storage/logs`, `/vendor` return 403/404. *Must*

## 29 Oct: production install
- [ ] Back up the (empty) database and note the `APP_KEY` and `BLIND_INDEX_KEY`; store both **separately from the database backup** (losing `APP_KEY` makes encrypted columns and 2FA secrets unreadable). *Must*
- [ ] Production `.env` from `.env.example`: `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SEED_DEMO_DATA=false`, `REQUIRE_2FA=true`, `TRUSTED_PROXIES` set if behind a proxy. *Must*
- [ ] Cron: one line running `php artisan schedule:run` every minute; confirm `schedule:list` shows 8 jobs and that the first night's backup file appears. *Must*
- [ ] Owner Admin signs in, changes the initial password, sets up 2FA, stores recovery codes offline; remove `ADMIN_INITIAL_PASSWORD` from `.env`. *Must*
- [ ] Company details, invoice footer and terms text in Settings (the terms page is a placeholder). *Must*
- [ ] Create staff accounts with the job presets; no shared logins. *Must*
- [ ] Import real master data (buyers, suppliers, products). Keep a copy of the source files.

## 30 Oct: launch day
- [ ] Morning: `buyingcore:doctor` clean; fresh backup taken **before** opening to users; rollback steps (`ROLLBACK.md`) printed. *Must*
- [ ] Open to a small first group; owner watches `storage/logs` and the Audit log for the day.
- [ ] Evening: confirm the night backup ran; verify it with `php artisan buyingcore:backup:verify`.

## After launch (week 1)
Weekly restore check, review failed logins and audit log, decide when to switch on SMS and online payment (each needs its own sandbox test per `INTEGRATIONS.md`), finish the open items in `PRODUCTION_READINESS.md`.

## Known risks you accept by launching on 30 October
MySQL 8 and PHP 8.2 are only proven by the staging steps above, not before. AQL tables are not verified against the standard (do not use AQL results for a buyer dispute until verified). Backups are not encrypted by the application. SMS, online payment, S3 and WhatsApp are not live-verified or not built. Accessibility and responsive checks were automated for admin pages only. Everything in `PRODUCTION_READINESS.md` marked open.

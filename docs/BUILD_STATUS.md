# BuyingCore: Build Status and Verification Report

Version 1.0.0. This is the honest final report required by the project specification (section 21). It says
what exists, what was actually executed, and what was not. Nothing is marked complete without evidence.

Legend used below: **Implemented** (code exists) · **Tests passed** (an automated test ran and passed in the
build sandbox) · **External config** (needs credentials or an outside account) · **Not verified** ·
**Not implemented**.

## 1. How the system was verified

| Item | Detail |
|---|---|
| Sandbox | Linux, PHP 8.3.6, Composer 2.8, SQLite (`pdo_sqlite`), plus **MariaDB 10.11.9 built from source** (no MySQL 8 server available). **No browser.** |
| Framework as tested | Laravel v12.69.3, PHPUnit 11.5.57, dompdf 3.1.6 (barryvdh/laravel-dompdf 3.1.2), Carbon 3.14.2, Faker 1.24.1 |
| How dependencies were obtained | The sandbox could not reach Packagist (policy block). Packages were cloned from their GitHub sources and installed by Composer from those clones. Versions from your own `composer install` may differ. `laravel/tinker`, `laravel/pint` and `nunomaduro/collision` were left out of the sandbox install. |
| Database used | SQLite (in memory for tests, a file for the install/smoke run). `lockForUpdate` does nothing on SQLite. |

## 1a. Changes after the first external review

Fixed and covered by new tests (about 52 cases): stock reservation for stock-only products (open orders claim stock, cancel releases, dispatch books out once, no phantom stock from packing), same-product stock total and row locks on order placement,
audited MOQ override on quotation conversion, payment reversal (append-only negative entry), past-date check
when editing an order. UI wording "Margin" is now "Markup". Two-factor sign-in (TOTP, recovery codes, `REQUIRE_2FA`) was added for all staff accounts: 37 tests, an independent Python TOTP client against a live `artisan serve` on MariaDB (21 steps: forced password change, required setup, code sign-in, replay refused, recovery code once), and parallel replay checks. **Still open and production-relevant:** `TRUSTED_PROXIES` is empty by default;
MySQL 8 itself has not been run (MariaDB 10.11.9 has: suite, install and a parallel-process script all pass); no `composer.lock` is
shipped; CDN files have no SRI; QC is not linked to delivery; no raw-material stock.

## 1b. MariaDB run

MariaDB 10.11.9 was compiled from the official GitHub source in the sandbox and used as a stand-in for MySQL.
All 513 tests pass on it (24 s). `tests/mysql/concurrency_check.php` starts parallel PHP processes: 12 orders
(12 unique numbers), 6 full payments (exactly 1 accepted, balance exact), 5 reversals of one payment (exactly 1
accepted), 6 orders of 100 for a stock of 100 (exactly 1 accepted). The first run found a real defect (raw unique-key error on simultaneous reversals; data was still
correct); it was fixed. The stock check was shown to need the row lock: with the lock removed, 6 and 2 of 6 orders were accepted in two runs; with it, exactly 1 in every run.

Known test caveat: on MariaDB one run of about 30 reported one failure that was not captured and never repeated
(cause unknown). Two suites must not run at the same time from one checkout (shared test storage folder).

## 2. Automated test results (actually executed)

| Suite | Cases | Assertions | Result |
|---|---|---|---|
| Unit (Money, AmountInWords, PhoneNumber, Csv, CleansInput, Totp) | 114 | 234 | **Passed** |
| Feature (23 files) | 437 | 1,971 | **Passed** |
| **Total** | **603** | **2,205** | **0 failures, 0 errors, about 20 s** |

The first real run had 22 failing cases (of 314 feature cases). The causes, all fixed, are listed in
`docs/TESTING.md`: two real code bugs (`Order::factory()` name clash; a Blade directive glued to a word that
crashed the guest tracking page for cancelled orders), one robustness fix (date filters in the accounts
summary) and five mistakes in the tests themselves. A regression test was added for the tracking page.

## 3. Other checks executed

| Check | Result |
|---|---|
| `php -l` on every PHP file | Clean |
| `node --check` on `public/js/*.js` | Clean |
| `php artisan view:cache` (compiles every Blade view) and `php -l` on the compiled files | Passed |
| `php artisan route:cache`, `config:cache` | Passed |
| `php artisan route:list` | 250 routes (matches `docs/ROUTES.md`; `route:list` shows one more in a local environment, Laravel's own storage route) |
| `php artisan schedule:list` | 7 scheduled commands as documented |
| `buyingcore:install` run twice on an empty SQLite file | Keys generated, schema migrated, seed data and Owner Admin created |
| `buyingcore:doctor` | "No blocking problems found" (warns about `MAIL_MAILER=log`, as designed) |
| `ensure-sequences`, `purge-otp`, `purge-unverified`, `reconcile-invoices` | Ran, exit code 0 |
| Live HTTP crawl under `php artisan serve` | Owner login with forced password change worked; 64 admin and 13 customer GET pages returned no 5xx. 404s were only for records missing from the demo data. |
| Earlier static checks (route/view/variable cross-check, Blade balance) | Superseded by the real run. |

## 4. Not verified (open)

- **MySQL 8 itself.** Done on MariaDB 10.11.9 only: full suite, install, doctor, rollback and re-migrate, and the parallel script (orders, payments, reversals). Not covered: MySQL 8 collation and JSON details, deadlocks under heavier load, more scenarios (delivery, invoice issue, purchase payments).
- **Browsers**: layout, responsive behaviour, JavaScript (order form row editor, chat polling, assistant widget, tracking map), accessibility.
- **PDF appearance** (the routes and bytes are tested; how the page looks is not). Known: no Bangla shaping, "BDT" instead of ৳.
- **Live mail (SMTP)**, **Gemini/Anthropic calls**, **Google Maps**: tests use fakes or the array mailer.
- **`composer install` from Packagist** with the shipped `composer.json`, and `php artisan test` (needs `nunomaduro/collision`).
- **cPanel and VPS deployments**: guides written from the code and standard practice; never executed on a real host.
- Performance and load, penetration test, `composer audit`, backups and restore drill.

## 5. Implemented modules

Customer site and portal (catalogue, tracking, registration with e-mail OTP, orders with MOQ, slips and PDFs,
invoices, messaging, notifications, profile, enquiries and quotations) · Orders, production, deliveries and
challans · Invoices and append-only payments, follow-ups · Customers · Products, categories, stock ledger ·
Merchandising (enquiries, styles, cost sheets, samples, quotations, conversion to order, factory assignment) ·
Suppliers and purchase orders · QC inspections · Expenses and accounts summary · Reports and CSV export ·
Audit log · Settings and staff permissions · Optional read-only AI assistant · Install, doctor and scheduled
maintenance commands.

## 6. Acceptance criteria trace (specification section 20)

"Tests passed" means the automated tests for it passed on SQLite; none has been checked on MySQL or in a browser.

| Requirement | Status |
|---|---|
| Registration and e-mail verification | Implemented · Tests passed · live SMTP not verified |
| Login and password recovery | Implemented · Tests passed |
| Product listing and search | Implemented · Tests passed (catalogue pages render) |
| Bulk order with server-side MOQ | Implemented · Tests passed |
| Unique order number | Implemented · Tests passed · 12 parallel orders gave 12 unique numbers on MariaDB · MySQL 8 not verified |
| Printable slip and PDF | Implemented · Tests passed (routes/bytes) · appearance not verified |
| Authorized order history and details | Implemented · Tests passed (ownership returns 404) |
| Delivery tracking | Implemented · Tests passed · map needs `GOOGLE_MAPS_API_KEY` (External config) |
| Customer-admin messaging | Implemented · Tests passed · polling JavaScript not verified in a browser |
| Invoice access | Implemented · Tests passed |
| Customer AI assistant with ownership limits | Implemented · Tests passed with fake provider · live provider not verified (External config) |
| Dashboard with real data | Implemented · page renders · figures not checked by a person |
| Order, production, delivery management | Implemented · Tests passed |
| Invoice generation and partial payments | Implemented · Tests passed |
| Master follow-up dashboard | Implemented · Tests passed |
| Customer management, product and category CRUD | Implemented · Tests passed |
| Messaging inbox, reports and exports, audit log, settings | Implemented · Tests passed |
| Owner-controlled staff management | Implemented · Tests passed |
| Laravel 12 | Yes (tested on v12.69.3) |
| MySQL 8 compatibility | **Partly verified**: suite and install pass on MariaDB 10.11.9; MySQL 8 itself not run |
| Secure authentication, explicit permissions | Implemented · Tests passed |
| Concurrency-safe numbering | Implemented by design · verified with 12 parallel processes on MariaDB · MySQL 8 not verified |
| Validated inputs | Implemented · Tests passed |
| Protected file access | Only product images are uploaded; there are no private uploads. Image validation is tested. |
| AI read-only tool architecture | Implemented · Tests passed |
| Automated tests, deployment docs, Markdown docs | Done (see section 12) |
| Beyond the specification | Merchandising, purchasing, QC, expenses were added at the owner's request |

## 7. Security controls implemented (details in `docs/SECURITY.md`)

Layered authorization (route middleware, Form Requests, Policies, ownership scopes returning 404) · no
`Gate::before` bypass · hashed OTP codes with attempt and resend limits · window-based login lockout and named
rate limiters · forced password change for issued credentials · encrypted personal columns and phone blind
index · append-only payments, receipts and audit log · CSP with nonce and other security headers · CSV
formula-injection protection · assistant limited to a read-only tool whitelist with redaction and quotas.
No penetration test was done.

## 8. Integrations needing outside setup

| Integration | Needed | State |
|---|---|---|
| SMTP mail | Host, port, credentials | Not verified live |
| Google Maps (tracking map) | JavaScript API key, referrer-restricted | Optional; status-only tracking without it |
| Gemini or Anthropic assistant | API key and model name | Optional; off by default; never called live |
| Courier, SMS, payment gateway | n/a | Not implemented |

## 9. Deployment readiness

| Target | Readiness |
|---|---|
| cPanel / shared host | Guide written (`docs/DEPLOYMENT_CPANEL.md`). Needs SSH or Terminal for `artisan`. **Not tested on a real host.** |
| VPS (Ubuntu, Nginx, PHP-FPM, MySQL) | Guide written (`docs/DEPLOYMENT_VPS.md`). **Not tested on a real server.** |
| Before going live | Complete `docs/PRE_LAUNCH_CHECKLIST.md`, especially a MySQL run of the test steps and a backup/restore drill. |

## 10. Checklist (specification section 21)

- [x] All required source files created (see `docs/FILES_INDEX.md`)
- [x] Database migrations reviewed (run on SQLite and MariaDB 10.11.9; **not** MySQL 8)
- [x] Routes and views cross-checked (and exercised by the real test run and `view:cache`)
- [x] Authorization tests executed (passed on SQLite)
- [x] Business integrity tests executed (passed on SQLite)
- [x] Assistant security tests executed (passed with a fake provider)
- [x] Installation command verified (`buyingcore:install` on SQLite)
- [~] MySQL integration tests: executed on MariaDB 10.11.9 (suite plus parallel script); **not** on MySQL 8
- [ ] Production configuration reviewed on a real server
- [x] Documentation completed (20 Markdown files plus screenshot guide)
- [ ] Deployment instructions reviewed by running them
- [x] Backup and recovery instructions written (restore drill **not** performed)

## 11. Known limitations and open items

PDFs print "BDT" and cannot shape Bangla · Bootstrap and
Chart.js load from a CDN without SRI · terms page is placeholder text · OTP is written to the log when
`MAIL_MAILER=log` · guest tracking by order number exposes coarse status (rate limited) · no key-rotation or
blind-index rebuild command · no purchase-order reconcile command · possible N+1 queries on some lists · no
tech-pack upload, T&A calendar, LC/packing list, raw-material stock, ledger/tax, payroll, SMS, payment gateway or
courier API. See `docs/FUTURE_WORK.md`.

## 12. Documentation set

`README.md`, `CHANGELOG.md`, and in `docs/`: ARCHITECTURE, DATABASE, ASSUMPTIONS, SECURITY, ASSISTANT, TESTING,
TROUBLESHOOTING, MANUAL_SETUP, DEPLOYMENT_CPANEL, DEPLOYMENT_VPS, PRE_LAUNCH_CHECKLIST, BACKUP_RECOVERY,
FUTURE_WORK, USER_MANUAL, ADMIN_MANUAL, ACADEMIC_PROJECT, DIAGRAMS, ROUTES (generated), FILES_INDEX
(generated), BUILD_STATUS (this file), and `screenshots/README.md`.

## 1c. Production-readiness round (backup, T&A, responsive)

- **Added:** `buyingcore:backup`, `buyingcore:backup:verify`, `buyingcore:ta-alerts`, the T&A calendar (table `ta_milestones`, 7 routes), a dashboard tile, and `docs/BACKUP_RESTORE.md`.
- **Executed and passed:** 513 tests / 1,941 assertions on SQLite and on MariaDB 10.11.9; concurrency scenarios A to H on MariaDB; real mysqldump/mysql backup and restore; a headless-Chromium sweep of 304 page views at four widths (0 overflowing after one header fix).
- **Not executed:** real MySQL 8; backup of a large database; S3 copy; real SMTP for the alert emails (Mail::fake and the log mailer only); the T&A digest as rendered in a real mail client; clicking through the T&A flow by hand; a month-grid calendar (not built).
- **Known weak spot, unexplained:** about 1 in 30 sequential full-suite runs on MariaDB showed one failure earlier in the project; not reproduced in this round (2 clean full runs), still not explained.


## 1d. Export and commercial module (L/C, Back-to-Back L/C, shipments, invoice, packing list)

- **Added:** permission `commercial`; tables `export_lcs`, `back_to_back_lcs`, `export_shipments`, `export_shipment_lines`, `export_packing_rows`; services `LcService`, `ShipmentService`, `CommercialNumberGenerator`; 4 controllers, 23 routes; four printable documents (Commercial Invoice, Packing List, EXP data sheet, B/L particulars) as HTML and PDF; number sequences `SHP-yyyy-nnnn` and `CI-yyyy-nnnn`.
- **Executed and passed:** 21 new tests in `tests/Feature/CommercialTest.php` (535 tests / 2,100 assertions on SQLite and on MariaDB 10.11.9); concurrency scenarios I, J, K on MariaDB; a headless-Chromium sweep of the 14 new or changed pages at 320/375/768/1280 px (0 overflowing of 56 page views, after fixing 3 layout problems found by the sweep); the four PDFs rendered and read; the draft form driven in a real browser at 375 px (an invalid price is refused with the input kept, a valid one saves). The invoice totals, BDT equivalent, cartons, weights and CBM on the rendered sample PDF were re-checked by hand.
- **Defects found by the checks and fixed:** (1) concurrency scenario I first showed 3 of 6 invoices issued against an L/C that only had room for one: the L/C row was read with a plain SELECT before it was locked, which on MySQL fixes the snapshot, so the invoiced total was read stale. The lock is now the first read (same fix in `updateBackToBack`). (2) printable documents scrolled sideways on phones. (3) the shipment tables were crushed on phones.
- **Mutation checks:** removing the L/C limit on issue, the limit on saving a draft, the packed-versus-invoiced quantity check, or the tolerance each made a named test fail.
- **Not executed:** real MySQL 8; clicking every button of the new module by hand (only the draft form was driven); real bank or forwarder acceptance of the data sheets; multi-currency rounding against a real bank's exchange-rate sheet; printing the HTML documents on paper.

## 1m. aamarPay and gateway selection
- **Executed and passed:** 12 new tests (658 tests / 2,996 assertions on SQLite and MariaDB 10.11.9; concurrency A to O pass); mutations killed: status code check, pay status check, provider domain check, BDT value check (a surviving mutant showed a missing test, added). One mutant survives by design: an IPN with a non-success code also triggers a lookup instead of being ignored; the lookup still decides, so no money risk.
- **NOT executed:** any real aamarPay call. The sandbox host is blocked from the build environment (HTTP 403 from the proxy, confirmed), so the integration follows the public reference pages only. Use `buyingcore:gateway-sandbox-check` on your server.

## 1l. Online payment reconciliation (audit item P-01)
- **Executed and passed:** 6 new tests (658 tests / 2,996 assertions on SQLite and MariaDB 10.11.9; concurrency A to O pass); mutations killed: back-off removed, expiry removed, give-up removed, age check removed, validation bypassed.
- **NOT executed:** the real SSLCommerz transaction-query service (format taken from documentation, unverified); the scheduler itself on a real server.
- **Still open from P-02:** "Needs review" has no resolve action and no e-mail alert.

## 1k. Security review round (Phase One of the audit plan)
- **Method:** two fresh reviewers. (a) Authentication, OTP, 2FA, password reset, sessions, uploads/downloads, XSS/SSRF/redirects: read plus 2 throwaway tests, found no Critical or High. (b) Authorization: a data-driven test requested about 230 non-public routes as guest, customer, supplier, staff without permission, staff with an unrelated permission, admin and owner (0 violations), plus cross-customer and cross-supplier requests on orders, invoices, quotations, messages, notifications and purchase orders (all 404), and deactivated-session checks. A first attempt of (b) ran out of usage and was repeated.
- **Fixed with regression tests (SecurityHardeningTest):** reset-form account-type oracle; 2FA enrolment without password; no session rotation after 2FA changes; no per-account login ceiling (a config placement mistake in my own first version of this fix was caught by its test: the limit read as 0).
- **Needs your decision (not changed, because it is a business rule):** (1) the `reports` permission lets staff export orders, customers, invoices and payments reports without the matching module permission; (2) the order page shows the invoice list (number, totals, status) to staff who hold `orders` but not `invoices`; (3) the assistant's follow-up summary includes live invoices for `orders`-only staff. Admin role can read the audit log (as documented).
- **Open, low:** forgot-password mail is sent inside the request (timing difference for registered emails); other sessions of a user are not ended when 2FA changes (only the current session and remember-me are rotated); EXIF data in product images is kept; macro/external-link scan of uploaded Office files is not done (served as downloads only); pending OTP sessions have no expiry; GET message pages mark messages read.
- **Not covered by any reviewer:** SSLCommerz callback beyond host checks (covered separately in 1i/1j), assistant prompt-injection, deployment web-server config, MySQL-specific collation behaviour, real-browser CSRF/CSP.

## 1j. Second independent review (two fresh reviewers: Laravel code, UI/UX; read-only, no prior conclusions given)
- **Fixed after the review (658 tests / 2,996 assertions on SQLite and MariaDB; concurrency A to O pass):**
  - a second "Pay online" click or tab created a second charge for the same balance: now only one open attempt per invoice for 10 minutes;
  - sandbox credentials on a production site were accepted as real money: "Pay online" is now hidden when `APP_ENV=production` and sandbox is on, and `doctor` warns;
  - failed SMS attempts did not count toward the daily cap: they do now;
  - accessibility: skip link, `<main>`, one `<h1>` per admin page, visible focus on dark navigation, reduced-motion rule, field errors and help tied to inputs (`aria-invalid`, `aria-describedby`), menu button state, accessible names on invoice buttons, alerts vs status messages, larger tap targets and 16 px inputs on phones/tablets.
- **Found and NOT fixed (open, in priority order):**
  1. An online payment whose validation call fails and whose IPN never arrives stays "waiting"; there is no scheduled re-check against SSLCommerz's transaction-query API. Staff must look at *Online payments* and the SSLCommerz panel.
  2. "Needs review" has no resolve button and sends no notification; staff must open the list.
  3. Backups are not encrypted and off-site copies are never pruned; a failed off-site copy reports the whole backup as failed and skips local pruning.
  4. The restore check may start imported events in the scratch database if the MySQL event scheduler is on (suspected, not verified).
  5. SMS and gateway calls run inside the web request (up to 8 to 15 s on a slow gateway); no queue job yet.
  6. AQL sample for AQL 4.0 on lots above 35,000 uses the larger AQL 2.5 sample in the minor check; verify against the real Z1.4 table.
  7. Small unlocked reads: AQL order-cancelled check, material PO check, factory capacity update; `reorder_level` 0 is rejected.
  8. UI not changed: about 30 inline `style=` attributes, a few hard-coded colours, some filter inputs rely on placeholders, the customer invoice table still scrolls sideways on very narrow phones, no dark mode.
- **Not reviewed by either reviewer:** most older controllers and services, uploads, authentication/OTP/2FA flows, migrations other than the newest, the assistant, and any page in a real browser for the UI review (static only).

## 1i. SMS, online payment, off-site copy
- **Executed and passed:** 28 new tests (658 tests / 2,996 assertions on SQLite and MariaDB 10.11.9); concurrency scenario O (6 parallel gateway callbacks: one payment) on MariaDB, scenarios A to O all pass; mutations killed: amount comparison, transaction-id comparison, VALID-status check, risk check, "already final" check (survived once, a stale-copy test was added), backup read-back; 5 real HTTP checks that the callback route needs no CSRF and sets no cookie; admin pages at 320/375/768/1280 px: 0 overflow.
- **Also fixed while testing:** a test-order dependency (BackupTest rebuilds the schema outside a transaction and could break the next test class).
- **NOT executed:** any real SMS gateway, the real SSLCommerz sandbox or live service, real S3, MySQL 8, the customer-side invoice page in a real browser (feature tests render it), WhatsApp (not built).

## 1h. Role presets

- **Added:** `App\Support\RolePresets`, a preset button row on "Add staff" and on a staff member's permissions, and a click handler in `public/js/app.js`. Presets are data only; saving goes through the unchanged `UserAdminService` checks.
- **Executed and passed:** 4 new tests (658 tests / 2,996 assertions on SQLite and MariaDB 10.11.9); in headless Chromium at 375 px each button ticked exactly its modules and "Clear all" cleared them, with no sideways overflow.
- **Not covered:** the module lists inside the presets are my suggestion for each job, not a rule from your company; check them with the people who hold those jobs. Presets are not roles: editing a preset later does not change accounts already created.

## 1g. Supplier portal and material stock

- **Added:** role `supplier` with `users.supplier_id`; `SupplierPortalService`, `PortalController`, `SupplierLoginController`; `MaterialService`, `Material`, `MaterialMovement`, `MaterialController`; purchase-order columns `promised_date`, `supplier_confirmed_at`, `supplier_confirmed_by`. No new permission: staff use `suppliers`.
- **Executed and passed:** 21 new tests (599 tests / 2,656 assertions on SQLite and MariaDB 10.11.9); concurrency scenarios M (6 parallel issues of 4 from 10 in stock: exactly 2 accepted, stock 2, consistent with the movements) and N (6 parallel logins onto a supplier holding 3 of 5: exactly 2 accepted); eight mutations (negative stock allowed, portal query not scoped by supplier, supplier-active check removed, assistant open to suppliers, past delivery date allowed, 4-decimal quantity allowed, login limit removed) each made a test fail; one test (assistant) was too weak at first because the assistant is off in tests, and was fixed; headless-Chromium sweep of 40 page views at 320/375/768/1280 px (0 overflowing, supplier pages included).
- **Concurrency harness note:** scenario L reported 17 files on disk once in 5 runs, then passed in 7 consecutive runs. The cause was not proven; the most likely one is files left by an earlier aborted run. The harness now empties the folder before the scenario. If it ever fails again, treat it as a real orphan-file bug.
- **Not executed:** real MySQL 8; email to the supplier (no email is sent when a login is created or an order is placed: staff tell the supplier the temporary password); a hand click-through; a browser sign-in as a supplier on a real server.

## 1f. AQL inspection and factory compliance

- **Added:** migrations `qc_inspections` AQL columns, `qc_defects`, `factory_certificates` and supplier capacity columns; `App\Support\AqlPlan`, `QcService::recordAql`, `FactoryComplianceService`, controllers/routes/views for the AQL form, report (HTML and PDF), capacity and certificates, and a non-blocking warning after assigning a factory. No new permission (`qc`, `suppliers`).
- **Executed and passed:** 27 new tests (658 tests / 2,996 assertions on SQLite and MariaDB 10.11.9); five mutations (major limit exclusive, critical check removed, sample size not the larger one, duplicate-certificate check inverted, expiry equal to issue date allowed) each made a test fail (two survived the first test set, so two tests were added); a headless-Chromium sweep of 32 page views at 320/375/768/1280 px (0 overflowing; the factory page's certificate table scrolls sideways inside its card on a phone by design).
- **Not executed / not verified:** every cell of the sampling table against the real standard (see ASSUMPTIONS); real MySQL 8; a hand click-through; the PDF was rendered by the tests but not checked by eye; no concurrency scenario was added (the certificate checks lock the factory row first, but only SQLite/MariaDB serial runs exercised them).
- **Smoke-test note:** the local smoke database held orders encrypted with an older key (page error "MAC is invalid"); it was re-encrypted for the sweep. This was test data, not a code fault.

## 1e. Tech pack and BOM costing

- **Added:** tables `style_bom_lines` and `style_files`; `BomService` (cost per piece from consumption, wastage and unit price), `TechPackService` (upload, delete, content checks), `StyleTechPackController`, the page "Tech pack & BOM" per style, and a "Fill material lines from BOM" button on the cost sheet (it only pre-fills the form; nothing is saved until the person presses Save). No new permission: it uses `merchandising`.
- **Executed and passed:** 16 new tests in `tests/Feature/TechPackTest.php` (551 tests / 2,205 assertions on SQLite and MariaDB 10.11.9); concurrency scenario L (6 parallel uploads onto a style holding 12 of 15 files: exactly 3 accepted, 15 rows, 15 files on disk); five mutations (no wastage, no rounding, no content check, no file-count limit, no clean-up of a refused upload) each made a test fail; a headless-Chromium sweep of 20 page views at 320/375/768/1280 px (0 overflowing); a real browser upload through the form.
- **A test expectation was wrong, not the code:** the extreme-value case was first written as 1,999,998.00; worked by hand it is 1,999,997.98 and the code was right.
- **Not executed:** real MySQL 8; virus scanning of uploads (none is done, see ASSUMPTIONS); very large file uploads against the real PHP `upload_max_filesize` / `post_max_size` of a production server (the app limit is 10 MB, the server limits must be at least that); a hand click-through of every button; image thumbnails (not built).

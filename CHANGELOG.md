# Changelog

All notable changes are listed here. Format follows Keep a Changelog; versions follow Semantic Versioning.

## [1.0.0] - unreleased

### Second payment gateway: aamarPay
- **Added:** aamarPay next to SSLCommerz. `PAYMENT_GATEWAY=sslcommerz|aamarpay` chooses the one customers are offered; each attempt stays with the provider it started on, so switching never strands an open payment. Money is recorded only after aamarPay's Search Transaction service (looked up by our own transaction id) reports status 2 and "Successful" and transaction id, BDT amount and currency match exactly; its success/fail pages and IPN are only triggers. Cancel and fail pages also accept a plain GET (redirect only, no change). **Added:** `buyingcore:gateway-sandbox-check` to try a provider's sandbox for real from your own server (no database writes; refuses live mode).
- 12 new tests (658 total, 2,996 assertions; SQLite and MariaDB 10.11.9). **Not run against the real aamarPay sandbox** (blocked from the build environment): see `docs/INTEGRATIONS.md`.

### Online payment reconciliation
- **Added:** `buyingcore:reconcile-online-payments` (every 10 minutes). An attempt with no callback after 10 minutes is looked up at the gateway with growing waits (10, 20, 40 ... up to 120 minutes). If the gateway lists a valid transaction the normal validation service still decides; if it holds none for 24 hours the attempt is closed as expired; if the gateway cannot be asked 8 times the attempt goes to "Needs review". A late genuine payment still settles an expired attempt. 6 new tests (658 total, 2,996 assertions; SQLite and MariaDB 10.11.9).

### Security review round (auth, uploads, authorization)
- **Fixed:** the reset-password form told apart staff and customer emails (the 12-character rule ran before the token check): the stricter rule now runs only after the token matches. **Fixed:** starting two-factor setup now needs the current password; confirming or disabling two-factor starts a new session and remember-me token. **Added:** a second, looser failed-login ceiling per account whatever the IP (30 per 15 minutes; accent-folded).
- `composer.lock` is now included. 6 new tests (658 total, 2,996 assertions; SQLite and MariaDB 10.11.9).

### SMS, online payment, off-site backup copy
- **Added:** SMS for order status and invoice issue to customers who opted in (generic https gateway; daily cap; logs hold counts only). **Added:** "Pay online" with SSLCommerz on issued invoices (full balance, BDT 10 to 500,000): the payment is recorded only after the gateway's validation service confirms it and transaction id, currency and amount match; anything else is held as "Needs review" (Admin > Online payments). **Added:** S3-compatible copy of backups, with a read-back of the remote size. WhatsApp is **not** built. See `docs/INTEGRATIONS.md`.
- A missing variable in the new online flag of `InvoiceService::recordPayment` was caught by the new tests before release.
- 28 new test cases (658 total, 2,996 assertions; SQLite and MariaDB 10.11.9); concurrency scenario O (6 parallel callbacks, exactly one payment). Nothing was run against a real SMS gateway, SSLCommerz or S3.

### Role presets (this round)
- **Added:** job presets on the staff forms: Senior Merchant, Junior Merchant, Commercial Manager, QC Inspector, Accountant. A preset only pre-ticks the module boxes; what is saved is the ordinary permission list, so nothing new can be granted that the form could not grant before. No new library; presets are never owner-only modules.
- 4 new test cases (603 total, 2,733 assertions; SQLite and MariaDB 10.11.9); the buttons were also clicked in a real browser at 375 px.

### Supplier portal and material stock
- **Added:** a `supplier` login type. Staff with the Suppliers permission create up to 5 logins per supplier from the supplier page. A supplier signs in to `/supplier`, sees only its own placed purchase orders (not drafts, payments, notes or any other module) and gives a delivery date, which staff see on the purchase order.
- **Added:** material stock (fabric, trims, accessories, packaging): receive, issue (optionally to an order), adjust with a reason; exact quantities to 3 decimals, never below zero, append-only history, low-stock flag. Separate from finished-goods stock and from purchase orders.
- **Changed:** the AI assistant is not offered to supplier logins; supplier logins follow the 12-character password rule; a supplier login stops working when its supplier is deactivated.
- 21 new test cases (599 total, 2,656 assertions; SQLite and MariaDB 10.11.9); concurrency scenarios M and N.

### AQL inspection and factory compliance
- **Added:** AQL inspection report: the sample size and accept/reject numbers come from the lot size (ANSI/ASQ Z1.4 / ISO 2859-1, general level II, normal, single sampling, AQL 2.5 and 4.0, lots of 151+), defects are entered as lines by class, and the verdict is calculated (passed only with 0 critical, major <= Ac and minor <= Ac). Printable report and PDF. The manual QC form is unchanged for other plans.
- **Added:** factory capacity (lines, workers, pieces per day) and compliance certificates with expiry (valid / expiring in 30 days / expired) on factory suppliers. Assigning a factory is never blocked; a warning shows when there is no valid certificate or the stated capacity cannot meet the requested date.
- 27 new test cases (578 total, 2,503 assertions; SQLite and MariaDB 10.11.9).

### Tech pack and BOM costing
- **Added:** per-style Tech pack files (PDF, PNG, JPG, XLSX, DOCX; 10 MB; 15 per style; private storage; content-checked; staff only) and a bill of materials with consumption, wastage and unit price whose cost per piece is calculated in whole-number arithmetic. The cost sheet can be pre-filled from the BOM (review, then save). Concurrency scenario L.
- 16 new test cases (551 total, 2,205 assertions; SQLite and MariaDB 10.11.9).

### Export and commercial module
- **Added:** Master L/C and sales contract records; Back-to-Back L/Cs (total may not exceed the Master, optional percent cap `LC_B2B_MAX_PERCENT`); export shipments with a Commercial Invoice and Packing List whose amounts, cartons, weights and CBM are all calculated by the system; the L/C limit (amount plus tolerance) enforced when a draft is saved and again, under a row lock, when the invoice is issued; EXP data sheet and B/L particulars for the bank and forwarder; PDFs for all four; permission `commercial`; navigation group "Export & commercial"; concurrency scenarios I, J, K.
- **Currency:** the ledger stays BDT. L/C and shipment documents carry USD, EUR or BDT and an optional BDT-per-unit exchange rate saved with the invoice.
- **Fixed during this round:** L/C row read before it was locked (stale total under MySQL REPEATABLE READ, found by concurrency scenario I); printable documents overflowed on phones.
- 22 new test cases (535 total, 2,100 assertions; SQLite and MariaDB 10.11.9).

First complete build. The full automated suite (513 test cases) passes on Laravel 12 with SQLite in a build sandbox; **MySQL 8, browsers and live external services are still unverified** (see "Not verified").

### Added
- **Customer site:** public home, product catalogue, public order tracking (status only for guests), terms page (placeholder text), registration with email OTP, login, password reset, profile.
- **Ordering:** bulk orders with a minimum order quantity (default 100, editable), order slip (HTML and PDF), customer order list/detail/timeline, own-order cancellation, order notifications (portal and email).
- **Order-to-cash:** production entries with lock-in, deliveries and challans (PDF), status machine, invoices (draft, issue, cancel, email, PDF), payments (append-only), follow-up tasks, stock ledger, nightly invoice reconcile.
- **Messaging:** customer to team conversation with unread counters and polling.
- **Admin panel:** dashboard, orders, production, deliveries, invoices, payments, customers, products and categories (image upload), reports and CSV exports, audit log, settings, staff and per-module permissions (owner-only for settings and staff).
- **Suppliers and purchasing:** suppliers (material or factory), purchase orders (draft, ordered, receiving, supplier payments, cancel).
- **Quality control:** sampled inspections with defect classes and result rules.
- **Expenses and accounts:** expenses (void with reason), cash and accrual summary, receivable/payable.
- **Merchandising:** enquiries (portal and staff-entered), styles, internal cost sheets with margin, quotations (draft, send, accept/decline, expiry), staff-tracked samples, conversion of an accepted quotation into an order (hidden style products, MOQ applies, one transaction), factory assignment on orders.
- **AI assistant (optional, read-only):** Gemini or Claude provider, tool whitelist, keyword fallback, rate limits.
- **Security:** layered authorization, ownership scopes (404), OTP with hashed codes, login lockout, named rate limiters, encrypted columns, phone blind index, CSP with nonce and other headers, audit log with redaction.
- **Operations:** `buyingcore:install`, `doctor`, `ensure-sequences`, `purge-otp`, `purge-unverified`, `reconcile-invoices`, `test-mail`; scheduler entries.
- **Tests:** 17 Feature test files (302 test methods) and 5 Unit test files (27 methods, 102 cases with data sets).
- **Documentation:** architecture, database, assumptions, security, assistant, testing, setup, cPanel and VPS deployment, pre-launch checklist, backup, troubleshooting, user and admin manuals, future work, academic report package, diagrams, routes, files index.

### Added in the production-readiness round
- **Database backup and a real restore check:** `buyingcore:backup` (nightly, gzip, sha256, retention, optional second disk, failure email) and `buyingcore:backup:verify` (restores into a scratch database and compares tables; weekly). Doctor warns on a stale or missing backup. See `docs/BACKUP_RESTORE.md`.
- **Time & Action calendar:** milestones per order, a template worked backwards from the delivery date, planned and actual dates with early/late variance, an overview page (overdue, due soon, orders without a calendar), a dashboard tile, and a daily email digest to the responsible person (fallback: order creator, then Owner Admins). Migration `2026_10_19_000001_create_ta_milestones_table`.
- **Responsive pass in a real browser:** every page was opened in headless Chromium at 320, 375, 768 and 1280 px (guest, customer, admin). Before the fix 47 page views overflowed sideways (46 at 320 px, 1 at 375 px) because the admin header had grown (the new Security/2FA link); after the fix 0 of 304 do. New CSS: wrapping header, `max-width` on images and charts, touch-sized buttons. `tests/browser/responsive_check.py` repeats the check.
- 44 new test cases (513 total, 1,941 assertions; SQLite and MariaDB 10.11.9). Concurrency check extended with G (parallel "create calendar") and H (parallel "mark done").

### Changed after the first external review
- Stock check for the same product on several order lines is now a total; product rows are locked while an order is placed.
- Quotation conversion below the MOQ is possible with a written, audited reason (staff only).
- Payment reversal: a new negative, append-only entry linked to the original; one reversal per payment; invoice balance and status recalculated; migration `2026_10_18_000001_add_reversal_to_payments_table`.
- Stock reservation for stock-only products: open orders claim stock; new orders may use only the free quantity; the catalogue, order form and product pages show the free quantity; cancelling releases it. Completing production of a stock-only item no longer adds phantom stock, so dispatch really reduces stock (review item 3).
- Editing an order can no longer move the requested date into the past.
- The cost sheet label "Margin" is now "Markup (% on cost)".
- Two-factor sign-in for Staff, Admin and Owner Admin: authenticator app (TOTP, RFC 6238 test vectors pass), 8 one-time recovery codes, replay protection, wrong-code lockout, Security page, `REQUIRE_2FA`, Owner reset for a lost phone, doctor check. Migration `2026_10_18_000002_add_two_factor_to_users_table`. No QR code (setup key is typed); customers are not covered.
- 52 new test cases in this round (513 total, 1,941 assertions; passing on SQLite and on MariaDB 10.11.9).
- New `tests/mysql/concurrency_check.php` (parallel orders, payments, reversals). It exposed that simultaneous reversals of one payment could end in a raw unique-key error; row locks are now taken before any plain read and the error is turned into a validation message.

### Fixed during the first real test run
- `Order::factory()` clashed with the factory relation (renamed `assignedFactory()` on `Order`, `Costing`, `Sample`).
- Guest tracking page crashed for cancelled orders (Blade directive glued to a word); regression test added.
- `AccountsService` date filters use `whereDate` so the last day of a period is never dropped.
- Several incorrect test expectations were corrected (see `docs/TESTING.md`).

### Verified (build sandbox, SQLite)
- PHPUnit 513 cases / 1,941 assertions pass; all Blade views compile; route/config cache work; install, doctor, scheduler list and maintenance commands run; 77 pages crawled over HTTP without a server error.

### Not verified
- MySQL 8 itself. (Suite, install and a parallel-process check did pass on MariaDB 10.11.9.)
- Rendering in a real browser, JavaScript behaviour, PDF appearance.
- Live SMTP delivery, Google Maps, Gemini and Anthropic calls.
- `composer install` from Packagist with the shipped `composer.json`; performance and load behaviour; penetration test.

### Known limitations
Stock-only products are not reserved · PDFs print "BDT" and cannot shape Bangla · CDN assets without SRI · guest tracking by sequential order number · OTP written to the log when `MAIL_MAILER=log` · terms page is a placeholder · no tech-pack upload, T&A calendar, LC/packing list, raw-material stock, ledger/tax, payroll, SMS, payment gateway or courier API. See `docs/FUTURE_WORK.md`.

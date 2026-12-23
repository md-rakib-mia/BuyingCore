# BuyingCore Architecture

*A Web-Based ERP Solution for Buying House.* This document describes what is **in the code today**.
Status of everything below: the application boots and the full automated suite passes on Laravel 12 with
SQLite; it has **not** been run against MySQL 8 or in a browser (see README, "honest status"). Diagrams use Mermaid and render on GitHub and most Markdown viewers.

## 1. System context

```mermaid
flowchart LR
    C[Customer browser] -->|HTTPS| W[BuyingCore Laravel 12]
    A[Owner / Admin / Staff browser] -->|HTTPS| W
    G[Guest browser] -->|tracking, catalog| W
    W --> DB[(MySQL 8)]
    W -->|SMTP| M[Mail server]
    W -.->|optional HTTPS| L[Gemini or Claude API]
    W -.->|optional JS key| GM[Google Maps]
    CRON[cron: schedule:run] --> W
```

Actors: **guest** (catalog, order tracking), **customer**, **staff** (module permissions), **admin**, **owner_admin**.
No courier API is integrated; courier names are labels on a delivery record.

## 2. Technology stack

| Layer | Choice |
|---|---|
| Runtime | PHP 8.2+, Laravel 12 (new-style `bootstrap/app.php`, no Kernel classes) |
| Database | MySQL 8 (SQLite is used only for tests that do not need row locks) |
| UI | Blade, Bootstrap 5.3.3 and Chart.js 4.4.4 from jsDelivr (no SRI yet), vanilla JS in `public/js` |
| Auth | Session auth, email OTP for registration |
| PDF | barryvdh/laravel-dompdf (one Blade template serves HTML print and PDF) |
| Mail | Laravel Mail over SMTP; database notifications |
| AI | Provider-agnostic HTTP client for Gemini or Claude, with keyword fallback |
| Tests | PHPUnit 11: 658 test cases passing on SQLite and MariaDB 10.11.9 (not run on MySQL 8) |
| Money | Exact integer paisa in `App\Support\Money`; no floats, no bcmath |

## 3. Layered structure

```mermaid
flowchart TB
    R[routes/web.php + middleware] --> CT[Controllers]
    CT --> FR[Form Requests: validation + authorize]
    CT --> PO[Policies / Gates]
    CT --> SV[Services: business rules, transactions, locks]
    SV --> MD[Eloquent models + casts]
    MD --> DB[(MySQL)]
    SV --> OB[Observers] --> NT[Notifier] --> MAIL[Mail + DB notifications]
    CT --> VW[Blade views]
```

Rules the code follows:
- **Controllers stay thin**: authorize, call a service, redirect or render.
- **Services own the business rules** (state changes, stock, numbering, totals). They contain no permission
  checks, so every caller must pass a Policy or Form Request first.
- **Models** hold relationships, casts and scopes. Sensitive fields use `encrypted` casts.

### Directory map

| Path | Contents |
|---|---|
| `app/Http/Controllers` | 6 public/shared, `Auth/` (5), `Customer/` (7), `Admin/` (15) |
| `app/Http/Middleware` | `EnsureRole`, `EnsurePermission`, `EnsureAccountActive`, `ForcePasswordChange`, `SecurityHeaders` |
| `app/Http/Requests` | `Auth/` (6), `Customer/` (5), `Admin/` (17), `Concerns/ValidatesPhone` |
| `app/Models` | 21 models |
| `app/Policies` | 9 policies + `Concerns/Ownership` |
| `app/Services` | 17 services; `Assistant/` (4) and `Assistant/Llm/` (6) |
| `app/Support` | `Money`, `PhoneNumber`, `PendingOtp`, `LoginThrottle`, `PasswordRules`, `MailOutcome`, `Csv` |
| `app/Observers` | `OrderObserver`, `InvoiceObserver` |
| `app/Notifications`, `app/Mail` | 3 notifications; `OtpMail`, `InvoiceMail` |
| `app/Console/Commands` | install, doctor, test-mail, ensure-sequences, purge-otp, purge-unverified, reconcile-invoices |
| `resources/views` | layouts, components, partials, public, auth, customer, admin, documents, emails, errors (70 files) |
| `database` | 20 migrations, 6 factories, 7 seeders |
| `tests` | Unit (3 files) and Feature (4 files) |

## 4. Request pipeline and access control

Web middleware group (appended): `AuthenticateSession` then `SecurityHeaders`.

| Route group | Middleware |
|---|---|
| Public | none (tracking: `throttle:tracking-lookup`) |
| Guest-only | `guest` + named throttles (`login`, `register`, `password-reset`, `otp-verify`, `otp-resend`) |
| Any signed-in user | `auth`, `active`, `password.changed` |
| `/account/*` (name `customer.`) | + `role:customer` |
| `/admin/*` (name `admin.`) | + `role:owner_admin,admin,staff`, then per module `permission:<module>` |

Authorization is layered, and no layer is skipped:
1. **Route middleware**: role, then permission (comma means any-of).
2. **Form Request** `authorize()` plus validation.
3. **Policy / Gate** per model or module (`view-reports`, `view-audit-log`, `view-accounts`, `manage-settings`, `view-follow-ups`, `use-assistant`). There is deliberately **no `Gate::before` bypass**.
4. **Ownership scopes**: customers query through `forCustomer`, so another customer's record returns **404**, not 403.

Permissions: `orders, production, deliveries, invoices, payments, customers, products, messages, reports, audit_logs, merchandising, suppliers, qc, accounts, settings, staff`.
`settings` and `staff` are owner-only. Owner has everything; admin has everything except owner-only; staff has only granted modules.

## 5. Domain model

```mermaid
erDiagram
    users ||--o{ user_permissions : has
    users ||--o{ otp_codes : has
    users ||--o{ orders : places
    users ||--o{ messages : thread
    users ||--o{ assistant_conversations : owns
    categories ||--o{ products : groups
    products ||--o{ inventory_movements : ledger
    products ||--o{ order_items : ordered
    orders ||--|{ order_items : contains
    orders ||--o{ production_entries : produced
    orders ||--o{ deliveries : shipped
    orders ||--o{ invoices : billed
    orders ||--o{ follow_up_tasks : tracked
    order_items ||--o{ production_entries : progress
    deliveries ||--|{ delivery_items : carries
    order_items ||--o{ delivery_items : delivered
    invoices ||--|{ invoice_items : lines
    delivery_items ||--o{ invoice_items : billed_from
    invoices ||--o{ payments : paid_by
    assistant_conversations ||--o{ assistant_messages : holds
    users ||--o{ activity_logs : acts
    users ||--o{ enquiries : "asks (customer_id)"
    enquiries ||--|{ styles : lists
    styles ||--o| costings : "internal cost sheet"
    costings ||--|{ costing_items : lines
    styles ||--o{ samples : tracked
    enquiries ||--o{ quotations : quoted
    quotations ||--|{ quotation_items : lines
    styles ||--o{ quotation_items : "quoted style"
    quotations |o--o| orders : "converted to"
    suppliers |o--o{ orders : "factory"
```

Other tables: `settings` (key/value), `number_sequences` (unique per type+year), `notifications`, `password_reset_tokens`.
The spec's core tables are all present; the extra ones are `number_sequences`, `follow_up_tasks`, `notifications`, `delivery_items`, `invoice_items`.

Key data rules:
- **Foreign keys** to business records use `restrictOnDelete`; user references on audit-style columns use `nullOnDelete`.
- **Encrypted at rest** (Eloquent `encrypted` casts): phone, addresses, message bodies, payment/purchase/QC/merchandising notes (assistant messages are stored in plain text, see docs/SECURITY.md). Phone lookup uses a **blind index**: `HMAC-SHA256(normalized +8801XXXXXXXXX, BLIND_INDEX_KEY)` stored in `phone_index` / `contact_index`.
- **Mass-assignment protection**: `role`, `is_active`, `must_change_password`, statuses, order numbers and invoice totals are not fillable; services use `forceFill`.
- **Stock** is a signed ledger (`inventory_movements`), never an overwritten counter.
- **Soft deletes** on users; audit log is append-only.

## 6. Core workflows

### 6.1 Order lifecycle

```mermaid
stateDiagram-v2
    [*] --> placed
    placed --> in_production
    in_production --> ready
    ready --> dispatched
    dispatched --> delivered
    placed --> cancelled
    in_production --> cancelled
    delivered --> [*]
    cancelled --> [*]
```

- `OrderService` creates the order in one transaction: re-validates the **MOQ** (default 100 pieces, setting `default_moq`), allocates `BC-YYYY-00001`, writes lines and stock movements.
- Exact MOQ message: "Minimum order quantity is 100 pieces. Please order at least 100 pieces to continue."
- `syncFromProgress` advances the status automatically from production and delivery facts.
- Customers may cancel only their own order while it is still `placed` (`OrderPolicy::cancelOwn`). Later cancellation is staff-only.
- Locking order is always **orders, then order_items, then children**, to avoid deadlocks.

### 6.2 Production and delivery
- `ProductionService` records entries per order line; quantities cannot exceed what was ordered.
- `DeliveryService` creates deliveries from **eligible lines** (produced and not yet delivered), generates `challan_number`; the unique `tracking_code` is optional and typed in by staff (3-60 letters, digits or `. _ / -`), and moves status through `pending_dispatch, in_transit, out_for_delivery, delivered, delayed` using a transition table.
- Challan is rendered by `DocumentService` (HTML print and PDF).

### 6.3 Invoicing and payments
- Invoices are built only from goods on **delivered** deliveries that are not yet invoiced. `INV-YYYY-0001` numbers come from `SequenceAllocator`.
- States: `draft, issued, cancelled`. A draft is editable; once issued it is **immutable**. Discount types: none, fixed, percent (half-up rounding).
- `payments` are **append-only**. `payment_status` is `unpaid, partial, paid`; **overdue is derived** from due date, not stored. A nightly command reconciles invoice totals.
- `AmountInWords` prints the total in words (international or south-asian system via `AMOUNT_WORDS_SYSTEM`).

### 6.4 Numbering
`SequenceAllocator` runs one atomic `UPDATE last_value = last_value + 1` per (type, year), with rows pre-seeded by `buyingcore:ensure-sequences`, so concurrent requests cannot receive the same number. Not yet tested on real MySQL.

### 6.5 Registration and OTP
Register, then `PendingOtp` stores the user id in the **server session**. Verify and resend act **only** on that session user, never on a posted email or id. OTP: 6 digits, stored as an HMAC, expires in 10 minutes, 5 attempts (row-locked), 60-second resend gap. OTP mail is sent synchronously and is never queued.

### 6.6 Messaging
One thread per customer (`messages.customer_id`). Customers see only their own thread; staff with `messages` see all. Pages poll `/messages/poll` using `public/js/chat.js`.

### 6.7 Tracking
Public `/track` accepts a tracking code or order number. Guests see **status only**; address, phone and prices are never shown. The owner or staff additionally get a map (Google Maps if a key is set, otherwise a status-only fallback). Lookups are rate limited.

### 6.8 Suppliers and purchase orders
- `suppliers` hold contact details (phone, address and notes encrypted). A supplier is deactivated, never deleted.
- `PurchaseService` runs the life cycle: `draft` (editable) -> `ordered` (lines frozen) -> `partially_received` -> `received`, or `cancelled`. Cancelling is refused once goods were received or money paid.
- Items are **free-text materials**, not catalogue products; raw-material stock is not tracked. Receiving records quantities against lines (`purchase_receipts`, append-only) and refuses over-receiving.
- Supplier payments (`purchase_payments`, append-only) refuse overpayment, need a reference for non-cash methods, and update `amount_paid` and `payment_status`. Paying also needs the `accounts` permission (`PurchaseOrderPolicy::pay`).
- Numbers `PO-YYYY-0001` come from `SequenceAllocator` (type `purchase_order`).

### 6.9 Quality control
`QcService` records a sampled inspection (type, lot, sample, critical/major/minor defects, result) against an order and optionally one of its lines. Defect rate is computed, not stored. A lot with any critical defect cannot be recorded as **passed**. Inspections are immutable (no edit/delete route); a repeat check is a new record. No AQL tables are applied.

### 6.10 Expenses and accounts
`ExpenseService` records operating expenses; a wrong entry is **voided with a reason**, never edited or deleted. `AccountsService` gives a period summary: cash basis (customer payments in; supplier payments plus non-void expenses out), an accrual view (issued invoices minus placed POs and expenses), and today's receivable and payable. All sums are added in PHP with `Money::add`. This is management bookkeeping, **not** a general ledger, tax return, or VAT/AIT calculation.

### 6.11 Merchandising: enquiry to order
The buyer-facing front half of a buying house, kept deliberately light.

```mermaid
flowchart LR
    E[Enquiry<br/>new] --> S[Styles<br/>1 to 20]
    S --> C[Cost sheet<br/>per style, internal]
    S --> SM[Samples<br/>staff-tracked]
    C --> Q[Quotation<br/>draft then sent]
    Q -->|buyer or staff answers| A{Accepted?}
    A -->|no| R[Enquiry back to in review]
    A -->|yes| O[Order via OrderService::place<br/>MOQ applies]
    O --> F[Factory assigned]
```

- **Enquiry** (`ENQ-YYYY-0001`): submitted by the buyer in the portal or entered by staff. Status: new, in_review, quoted, accepted, converted, closed. Editable only while new or in review; once a quotation is sent the request is frozen.
- **Style**: garment type, fabric, colours, sizes, quantity, optional target price. Cannot be removed once it has a cost sheet, sample or quotation line.
- **Cost sheet** (`costings`, `costing_items`): cost per piece by category plus a margin. Price per piece = cost + margin % of cost, rounded half-up to the paisa. Internal: no customer-facing page or query loads it.
- **Quotation** (`QT-YYYY-0001`): draft (editable), sent (frozen, buyer notified), accepted or rejected. "Expired" is derived from `valid_until`, never stored. One sent quotation per enquiry at a time. The buyer may answer in the portal; staff may record an answer received by phone or email.
- **Conversion**: `QuotationService::convertToOrder` runs in one transaction. Each quoted style becomes a hidden product (`is_listed = false`, category `custom-styles`, inactive), then `OrderService::place` creates the order, so the **MOQ applies** and a failure rolls everything back. A quotation produces at most one order (`quotations.order_id` is unique). Needs both `merchandising` and `orders` permissions.
- **Samples** (proto, fit, pre-production, shipment): requested, in_development, sent, approved or rejected. Tracked by staff only; the buyer has no portal view of them.
- **Factory** (`suppliers.type = factory`, `orders.factory_id`): chosen on the order page (`orders` permission). Conversion auto-assigns it when every style's cost sheet names the same factory.

## 7. Notifications and mail

```mermaid
flowchart LR
    S[Service changes state] --> O[Observer]
    O -->|DB::afterCommit| N[Notifier]
    N --> DBN[(database notification)]
    N --> Q[ShouldQueue mail, sync driver by default]
```

`MailOutcome` is one of Sent, Queued, Skipped, Failed. The UI never says "delivered", only what the app actually knows. `Notifier` logs the error class and user id only.

## 8. AI assistant

```mermaid
flowchart LR
    U[User question] --> AS[AssistantService]
    AS -->|enabled and key set| P[Gemini or Claude provider]
    P --> T[Tool whitelist]
    AS -->|otherwise| FB[Keyword fallback]
    FB --> T
    T --> DB[(read-only queries)]
```

- Tools are a **read-only whitelist**, tagged by audience (customer or admin) and by required permission; `isAllowed` is re-checked inside `execute`.
- Tool results contain **no free-text fields** (person-written text is truncated and cleaned) so stored text cannot inject instructions.
- Keys travel in headers (`x-goog-api-key`, `x-api-key`), never in URLs or logs. API keys and `APP_KEY` are redacted from output.
- The fallback understands English, Bangla and Banglish keywords and replies in English.
- Provider request/response shapes follow public docs but have **not** been called live.

## 9. Security design

| Area | Control |
|---|---|
| Passwords | bcrypt; customers min 8 with letters and numbers; privileged min 12 with mixed case |
| Login | `LoginThrottle` keyed by login+IP, failures only, 5 per 15 min window, never a permanent lock; dummy hash compare against user enumeration |
| Sessions | `AuthenticateSession` ends other sessions on password change |
| Forced change | `ForcePasswordChange` for seeded or reset accounts |
| Headers | per-request CSP **nonce**, HSTS (HTTPS only), frame, referrer and content-type headers, `Cache-Control: no-store` for signed-in pages; `CSP_MODE=enforce|report|off` |
| Front end | no inline scripts or handlers; all JS is same-origin files |
| Uploads | product images only: JPG, PNG or WebP, max 2 MB, max 6000 px; SVG rejected; re-saved under a random name |
| Exports | CSV with UTF-8 BOM, formula-injection guard, streamed in batches; phone and address excluded |
| Audit | `AuditLogger` writes `activity_logs` for sensitive actions |
| Logging | never passwords, OTPs, keys or decrypted fields |

## 10. Documents and reports
`DocumentService` builds data for order slip, challan, invoice and reports; one Blade template per document serves HTML and dompdf (`$pdf` flag). PDFs print "BDT" because dompdf fonts lack ৳ and Bangla shaping. `ReportService` supports orders, production, deliveries, invoices, payments, customers and sales, with a 2,000-row on-screen limit and full CSV export.

## 11. Scheduler and commands

| Time (Asia/Dhaka) | Command |
|---|---|
| daily 00:10 | `buyingcore:ensure-sequences` |
| daily 01:00 | `buyingcore:reconcile-invoices` |
| daily 02:00 | `buyingcore:purge-otp` |
| Sunday 02:30 | `buyingcore:purge-unverified` |

Manual: `buyingcore:install` (generates keys only if empty, migrates, seeds, verifies the Owner Admin), `buyingcore:doctor` (read-only checks), `buyingcore:test-mail`. One cron entry running `schedule:run` is all a server needs.

## 12. Front end
- Layouts: `layouts/app` (public + customer), `layouts/admin` (sidebar filtered by permission).
- Components: `x-flash`, `x-field`, `x-status-badge`; `@money()` directive; layouts receive unread counters through View composers.
- JS: `app.js` (confirm dialogs, double-submit guard, bulk select, charts), `order-form.js` (dynamic lines and MOQ modal), `chat.js`, `assistant.js`, `tracking-map.js`.

## 13. Known limitations and open items
- Nothing here has run on real Laravel/MySQL yet; expect first-run fixes.
- Stock-only products are not reserved at order time.
- Some list pages may still lazy-load relations (N+1); lazy loading is logged outside production to find them.
- Guest tracking by sequential order number leaks coarse status; the throttle only mitigates it.
- Year rollover of sequences is mitigated by the scheduler, not proven.
- CDN assets have no SRI hashes; dompdf cannot render Bangla; OTP appears in the log when `MAIL_MAILER=log`.
- Built in a simple form: suppliers and purchase orders, QC inspections, expenses, an accounts summary, and merchandising (enquiry, style, cost sheet, quotation, sample, conversion to order). Not built: raw-material stock, a time-and-action calendar, tech-pack uploads, buyer-side sample approval in the portal, export documents (LC, packing list), a real general ledger and tax, HR/payroll, payment gateways, courier APIs, SMS.
- The supplier, QC, accounts and merchandising modules were added after the first review round and have had **less checking** than the core modules (see docs/TESTING.md).

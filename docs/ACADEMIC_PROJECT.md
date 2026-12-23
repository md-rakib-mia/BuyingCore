# BuyingCore: A Web-Based ERP Solution for Buying House

**Final Year Project Report: source material and draft chapters**

> **How to use this file.** It follows the 15-chapter structure of the report outline and is written from
> what is actually in the code (BuyingCore v1.0.0). Parts only the author can supply are marked
> `[AUTHOR: ...]`. Parts that were not run (MySQL, browser, live services) are marked **NOT EXECUTED**. Fill them in
> after the system has been installed and tested, and delete any sentence that stops being true.
> Nothing here claims a test passed, a page loaded, or a number was measured unless it says so.
> See `docs/BUILD_STATUS.md` for the current verification state.

---

## Front matter (to be completed by the author)

| Item | Content |
|---|---|
| Title | BuyingCore: A Web-Based ERP Solution for Buying House |
| Author | Rakib `[AUTHOR: full name, student ID]` |
| Degree | B.Sc. in Computer Science and Engineering, Uttara University |
| Supervisor | `[AUTHOR]` |
| Submission date | `[AUTHOR]` |
| Approval / Certification | `[AUTHOR: use the department template]` |
| Declaration | `[AUTHOR: use the department template]` |
| Acknowledgement | `[AUTHOR]` |
| Table of contents, list of figures, list of tables | Generate in the word processor after pasting the chapters |

---

## Project Proposal

| Item | Content |
|---|---|
| **Project title** | BuyingCore: A Web-Based ERP Solution for Buying House |
| **Background** | A garments buying house sits between foreign buyers and local factories. It receives enquiries, prices styles, arranges samples, places orders with factories, follows production, inspects quality, ships goods and collects money. In many small and mid-size buying houses these steps live in spreadsheets, chat messages and paper files. |
| **Problem statement** | Information is scattered, order status depends on whom you ask, prices and margins are hard to trace, and nobody can easily see which orders are late or which invoices are unpaid. |
| **Objectives** | Build one web application that covers the buying-house workflow from enquiry to payment, with role-based access, an audit trail, and a customer (buyer) portal. |
| **Scope** | Enquiry, styles, costing, samples, quotation, order, factory assignment, production tracking, QC, delivery and challan, invoice and payment, purchasing, expenses, reports, messaging, notifications, optional assistant. Out of scope in v1.0.0: shipping/customs documents (LC, BL, packing list), courier API, SMS, online payment gateway, REST API, mobile app, multi-currency, tax/VAT. |
| **Expected outcome** | A working Laravel web application, its documentation, and an automated test suite. |
| **Methodology** | Incremental development with documentation written alongside the code (requirements, analysis, design, implementation, tests). |
| **Technology stack** | PHP 8.2+, Laravel 12, MySQL 8, Blade, Bootstrap 5, vanilla JavaScript, Chart.js, dompdf, PHPUnit. |
| **Timeline** | See Chapter 11. `[AUTHOR: real dates]` |

---

## Abstract

*(Keep to one page in the final report. Edit the bracketed parts.)*

Garment buying houses coordinate buyers, factories and shipments, but many still run on spreadsheets and
messaging apps, which makes order status, costing and receivables hard to trace. This project presents
**BuyingCore**, a web-based ERP for a buying house. It follows the real workflow: a buyer submits an
enquiry with one or more styles; merchandisers build a cost sheet per style, add a margin, arrange samples,
and issue a quotation; when the buyer accepts, the quotation is converted into an order in one transaction;
the order is assigned to a factory, tracked through production and QC, delivered with a challan, invoiced
and paid. Purchasing from suppliers, expenses, reports, a message thread with each buyer, and an audit log
complete the system.

BuyingCore is built with Laravel 12, MySQL 8 and Blade/Bootstrap. It has four roles (owner admin, admin,
staff with per-module permissions, customer), policy-based authorization, encrypted personal data,
append-only financial records, exact integer-paisa money arithmetic, and an optional read-only AI
assistant. The code base has about 16,600 lines of PHP in `app/`, 96 Blade views and 401 test methods (513 test cases including data sets).

In a build sandbox (PHP 8.3, Laravel 12.69, SQLite) the complete automated suite of 513 test cases passed and
the application served its pages without server errors. **It has not yet been run on MySQL 8, in a browser,
or against live mail and AI services**, and no performance measurement exists.
`[AUTHOR: update this paragraph with your own final test run on your target stack.]`

**Keywords:** ERP, buying house, garments merchandising, Laravel, role-based access control, web application.

---

# Chapter 1: Introduction

### 1.1 Background
Bangladesh's ready-made garment sector relies on buying houses and merchandisers to connect foreign buyers
with factories. A single buyer enquiry can involve several styles, several sample rounds, cost negotiation,
factory selection, production follow-up, inspection, shipment and payment follow-up. Each step produces
information that other steps depend on.

### 1.2 Problem statement
In small and mid-size buying houses this information is kept in spreadsheets, e-mail, chat and paper.
The consequences are: duplicated data entry, no single source of truth for order status, prices and
margins that cannot be traced to a cost sheet, late deliveries noticed too late, and unpaid invoices lost
in follow-up. `[AUTHOR: add one real example from your own work or interviews, if you have one.]`

### 1.3 Motivation
A focused, web-based system can give buyers and staff the same view of an order, and give management a
dashboard and reports, without the cost and complexity of a general-purpose ERP.

### 1.4 Objectives
1. Model the buying-house workflow from enquiry to payment in one application.
2. Give each user only what their role allows (RBAC), and keep an audit trail.
3. Give buyers a portal to submit enquiries, accept quotations, place and track orders, and see invoices.
4. Keep money exact and financial records tamper-resistant.
5. Provide documentation and automated tests so the system can be maintained.

### 1.5 Scope
See the Project Proposal table above (in scope and out of scope).

### 1.6 Target users
| User | Needs |
|---|---|
| Buyer (customer) | Submit enquiries, review and accept quotations, place and track orders, view invoices, message the house |
| Merchandiser / staff | Handle enquiries, build costing, run samples, produce quotations, follow orders |
| Production / QC / logistics staff | Record production, inspections, deliveries |
| Accounts staff | Invoices, payments, expenses, reports |
| Admin | Every module except staff management and settings |
| Owner admin | Everything, including staff accounts, permissions and settings |
| Guest | Browse the catalog and look up coarse order status |

### 1.7 Expected outcome
A deployable Laravel application with 96 views, role-based modules, documentation and tests.

---

# Chapter 2: Existing System and Related Work

### 2.1 Existing solutions
`[AUTHOR: replace this paragraph with named systems you actually reviewed, each with a reference and an
access date. The categories below are general; do not present the table as a measured survey.]`

| Category | Typical examples | Typical characteristics |
|---|---|---|
| Manual / spreadsheet | Excel or Google Sheets plus e-mail and chat | Flexible and cheap; no access control, no audit trail, easy to overwrite, hard to share one live view |
| General commercial ERP | Large multi-industry ERP suites | Broad and powerful; costly to license and configure, and heavy for a small buying house |
| Garments / apparel ERP | Vendor products for factories and buying offices | Strong on garment-specific flows; pricing and customization vary by vendor |
| Custom in-house tools | Small internal web apps | Fit the house; quality and documentation vary |

### 2.2 Comparison (author's qualitative assessment)
The "Proposed" column describes **BuyingCore as implemented in the code**. The "Spreadsheet" column is a
general description of the approach, not of a particular file. Judge the commercial-ERP column yourself
after reviewing real products.

| Feature | Manual spreadsheets | Proposed (BuyingCore v1.0.0) |
|---|---|---|
| Buyer accounts and portal | No | Yes |
| Enquiry → styles → costing → quotation | Manual | Yes, with one-click conversion to an order |
| Sample tracking | Manual | Yes (status flow per sample) |
| Order status tracking | Manual | Yes (placed → in production → ready → dispatched → delivered, or cancelled) |
| Production tracking | Manual | Yes (per-order entries) |
| QC inspections | Manual | Yes |
| Role and permission control | None | Yes (4 roles, 16 module permissions; `settings` and `staff` are owner-only) |
| Audit log | None | Yes (append-only) |
| Central dashboard and reports | Manual | Yes |
| Invoices, payments, challan PDF | Manual | Yes |
| SMS notification | Manual | **No** (e-mail and in-app notifications only) |
| Shipping / customs documents | Manual | **No** (future work) |
| Offline use | Possible | No |

### 2.3 Problems found in existing approaches
No single view of an order; weak access control; no traceable link from cost sheet to price; no history of
who changed what.

### 2.4 Research / system gap
Small buying houses need something between a spreadsheet and a full ERP: the enquiry-to-payment workflow,
buyer self-service, and an audit trail, in a system one person can host and maintain.
`[AUTHOR: support the gap statement with the literature you reviewed.]`

---

# Chapter 3: Software Requirements Specification (SRS)

### 3.1 Functional requirements

| ID | Requirement | Where implemented |
|---|---|---|
| FR-01 | A visitor can browse the product catalog and look up the coarse status of an order by number | `CatalogController`, `TrackingController` |
| FR-02 | A buyer can register, verify e-mail with an OTP, log in, reset a forgotten password | `Auth\*` controllers, `OtpService` |
| FR-03 | A buyer can place, view, and cancel an order (only while it is `placed`) | `Customer\OrderController`, `OrderService` |
| FR-04 | A buyer can submit an enquiry with styles, withdraw it while it is editable, view and accept/reject quotations | `Customer\EnquiryController`, `Customer\QuotationController` |
| FR-05 | Staff can manage enquiries, styles, costings (cost lines + margin), samples and quotations | `Admin\Enquiry/Style/Costing/Sample/QuotationController` |
| FR-06 | An accepted quotation converts to an order in one transaction | `QuotationService`, `OrderService::place` |
| FR-07 | Staff can assign a factory and record production, QC inspections and deliveries (with challan) | `FactoryAssignmentService`, `ProductionService`, `QcService`, `DeliveryService` |
| FR-08 | Staff can create, issue and cancel invoices, record payments, e-mail an invoice, print PDF | `InvoiceService`, `PaymentController`, `DocumentService` |
| FR-09 | Staff can manage suppliers and purchase orders (place, receive, pay, cancel) | `PurchaseService` |
| FR-10 | Staff can record and void expenses and view an accounts summary | `ExpenseService`, `AccountsService` |
| FR-11 | Staff and buyer can exchange messages; users receive notifications | `MessageService`, `Notifier` |
| FR-12 | Staff can view reports and export orders as CSV | `ReportService`, `Admin\OrderController::export` |
| FR-13 | Owner admin can create staff, set per-module permissions, reset passwords, change settings | `UserAdminService`, `StaffController`, `SettingsController` |
| FR-14 | Every important change is written to an append-only audit log | `AuditLogger`, `ActivityLog` |
| FR-15 | Optional read-only assistant answers questions about the user's own data (customer) or business summaries (staff) | `Services\Assistant\*` |
| FR-16 | Follow-up tasks for overdue deliveries and unpaid invoices | `Admin\FollowUpController` |

### 3.2 Non-functional requirements

| ID | Requirement | Design response |
|---|---|---|
| NFR-01 Security | Authentication, authorization, data protection | Session auth, policies, route middleware, CSP, encrypted columns, throttling (Chapter 9) |
| NFR-02 Integrity | Money must be exact; records must not be silently altered | Integer paisa arithmetic; append-only models; row locks in transactions |
| NFR-03 Auditability | Who did what, when | `activity_logs` |
| NFR-04 Usability | Works on desktop and phone | Bootstrap 5 responsive layout `[AUTHOR: confirm on real devices]` |
| NFR-05 Maintainability | Understandable and testable | Thin controllers, services, 513 test cases, 20+ documents |
| NFR-06 Portability | Runs on shared hosting or a VPS | Standard Laravel; cPanel and VPS guides |
| NFR-07 Performance | Reasonable response on a small server | Indexes, pagination, cached settings; **not measured** (Chapter 8.6) |
| NFR-08 Localization | Currency BDT (৳), time zone Asia/Dhaka | `Money::SYMBOL`, app timezone |

### 3.3 User requirements
Summarized in section 1.6. Detailed workflows are in `docs/USER_MANUAL.md` and `docs/ADMIN_MANUAL.md`.

### 3.4 Hardware and software requirements

| | Minimum for a small deployment `[AUTHOR: confirm on your host]` |
|---|---|
| Server | 1 vCPU, 1–2 GB RAM, 5 GB disk, Linux |
| PHP | 8.2+ with the extensions Laravel needs (see `docs/MANUAL_SETUP.md`) |
| Database | MySQL 8 |
| Web server | Apache or Nginx, HTTPS |
| Client | Any current browser (JavaScript enabled) |
| Mail | SMTP account for OTP and invoice e-mail |

### 3.5 Constraints
- The system is a single web application with one database; no REST API for third parties.
- dompdf cannot shape Bangla text, and prints "BDT" instead of ৳ in PDFs.
- Bootstrap and Chart.js load from a CDN (no SRI hashes yet), so the browser needs internet access.
- Courier names are labels only; no courier integration exists.
- Developed by one student within the semester.

---

# Chapter 4: System Analysis

### 4.1 Use case diagram

```mermaid
flowchart LR
    G([Guest])
    B([Buyer])
    S([Staff])
    A([Admin / Owner Admin])

    G --- UC1(Browse catalog)
    G --- UC2(Track order by number)

    B --- UC3(Register and verify OTP)
    B --- UC4(Submit enquiry)
    B --- UC5(Accept / reject quotation)
    B --- UC6(Place and track order)
    B --- UC7(View invoice / challan PDF)
    B --- UC8(Message the house)

    S --- UC10(Handle enquiry, costing, samples)
    S --- UC11(Issue quotation / convert to order)
    S --- UC12(Assign factory, record production, QC)
    S --- UC13(Create delivery and challan)
    S --- UC14(Invoice, record payment)
    S --- UC15(Purchase orders, expenses)
    S --- UC16(Reports, follow-ups)

    A --- UC20(Owner Admin only: manage staff and permissions)
    A --- UC21(Owner Admin only: settings)
    A --- UC22(View audit log)
    A -.includes.- S
```

Staff only see the modules they have been granted. An admin has every module except `settings` and `staff`, which only the owner admin has.

### 4.2 Use case descriptions

**UC-04 Submit enquiry (buyer)**

| Item | Description |
|---|---|
| Actor | Buyer (logged in, verified) |
| Pre-condition | Active customer account |
| Main flow | 1. Open "Enquiries → New". 2. Enter title, optional description and target date. 3. Add one or more styles (name, garment type, quantity, optional fabric, colors, size range, target price). 4. Submit. 5. System creates the enquiry with status `new` and number `ENQ-YYYY-NNNN`. (No e-mail is sent for a new enquiry; staff see it in the enquiry list.) |
| Alternative | Validation fails: the form is shown again with errors. Too many submissions per minute: throttled. |
| Post-condition | Enquiry visible to the buyer and to staff with the `merchandising` permission. |

**UC-11 Issue quotation and convert to order (staff)**

| Item | Description |
|---|---|
| Actor | Staff with `merchandising` (and `orders` for the conversion) |
| Pre-condition | Enquiry with styles; each style has a costing |
| Main flow | 1. Create a quotation from the enquiry (unit price per style comes from its costing: cost + margin %, rounded half-up). 2. Set validity (0–180 days). 3. Send. 4. Buyer accepts (or staff records the decision). 5. Staff clicks "Convert to order". 6. System creates hidden products and the order in one transaction, links `quotations.order_id`, and sets the enquiry to `converted`. |
| Alternative | Buyer rejects: quotation `rejected`. Validity passed: shown as expired (derived, not stored). Convert fails (for example a minimum-order-quantity rule): the whole transaction rolls back. |
| Rules | Only one sent quotation per enquiry at a time. A quotation converts to at most one order (`quotations.order_id` is unique). |

**UC-06 Place and track order (buyer)**

| Item | Description |
|---|---|
| Main flow | Choose products and quantities (and size/color details), give delivery address and contact, submit. Order `placed`. Staff move it through `in_production → ready → dispatched → delivered`. The buyer sees status and can download the order slip. |
| Alternative | The buyer can cancel only while the order is still `placed`; staff can cancel from `placed` or `in_production` with a reason (`Order::TRANSITIONS`). |
| Rule | Status changes follow `Order::TRANSITIONS`; forward moves must match real production and delivery state. |

**UC-14 Invoice and payment (staff)**

| Item | Description |
|---|---|
| Main flow | Create a draft invoice from goods on delivered deliveries not yet invoiced, set discount and dates, issue it (number `INV-YYYY-NNNN`; once issued it cannot be edited), optionally e-mail it, record payments. Payment status moves unpaid → partial → paid. |
| Rule | Payments are append-only; an overpayment is rejected; a nightly command reconciles invoice totals. |

### 4.3 Context diagram

```mermaid
flowchart LR
    BUY[Buyer] -->|enquiries, orders, messages, decisions| SYS((BuyingCore))
    SYS -->|quotations, status, invoices, notifications| BUY
    STAFF[Staff / Admin] -->|costing, production, QC, delivery, payments, expenses| SYS
    SYS -->|reports, dashboards, follow-ups| STAFF
    GUEST[Guest] -->|catalog view, tracking number| SYS
    SYS -->|catalog, coarse status| GUEST
    SYS -->|OTP, invoice, status e-mail| MAIL[Mail server]
    SYS -.->|question, optional| LLM[AI provider]
    LLM -.->|answer| SYS
```

### 4.4 DFD level 0

```mermaid
flowchart LR
    BUY[Buyer]
    STAFF[Staff / Admin]
    P1((1 Accounts and access))
    P2((2 Merchandising))
    P3((3 Orders and production))
    P4((4 Delivery, invoicing, payment))
    P5((5 Purchasing and expenses))
    P6((6 Communication and reporting))
    D1[(D1 Users and permissions)]
    D2[(D2 Enquiries, styles, costings, quotations, samples)]
    D3[(D3 Orders, items, production, QC)]
    D4[(D4 Deliveries, invoices, payments)]
    D5[(D5 Suppliers, purchase orders, expenses)]
    D6[(D6 Messages, notifications, audit log)]

    BUY --> P1 --> D1
    STAFF --> P1
    BUY --> P2
    STAFF --> P2
    P2 <--> D2
    P2 -->|converted quotation| P3
    BUY --> P3
    STAFF --> P3
    P3 <--> D3
    P3 --> P4
    STAFF --> P4
    P4 <--> D4
    STAFF --> P5
    P5 <--> D5
    P1 & P2 & P3 & P4 & P5 --> D6
    D6 --> P6
    D3 & D4 & D5 --> P6
    P6 --> STAFF
    P6 --> BUY
```

### 4.5 DFD level 1 (process 2, Merchandising)

```mermaid
flowchart LR
    BUY[Buyer]
    STAFF[Staff]
    P21((2.1 Receive enquiry))
    P22((2.2 Cost styles))
    P23((2.3 Run samples))
    P24((2.4 Prepare quotation))
    P25((2.5 Buyer decision))
    P26((2.6 Convert to order))
    DE[(Enquiries and styles)]
    DC[(Costings and cost lines)]
    DS[(Samples)]
    DQ[(Quotations and items)]
    DO[(Orders and items)]

    BUY -->|enquiry, styles| P21 --> DE
    STAFF --> P22
    DE --> P22 --> DC
    STAFF --> P23
    DE --> P23 --> DS
    DC --> P24
    DE --> P24 --> DQ
    DQ -->|sent quotation| BUY
    BUY -->|accept / reject| P25 --> DQ
    STAFF -->|convert| P26
    DQ --> P26 -->|order + hidden products| DO
    P26 -->|status converted| DE
```

---

# Chapter 5: System Design

### 5.1 System architecture
Full description: `docs/ARCHITECTURE.md`. Summary:

```mermaid
flowchart TB
    Browser --> MW[Middleware: auth, active, role, permission, CSP]
    MW --> C[Controllers]
    C --> FR[Form Requests + Policies]
    C --> SV[Services: rules, transactions, locks]
    SV --> M[Eloquent models, casts, scopes]
    M --> DB[(MySQL 8)]
    SV --> OB[Observers → Notifier]
    OB --> MAIL[Mail and in-app notifications]
    C --> V[Blade views, Bootstrap, vanilla JS]
    CR[cron: schedule:run] --> CMD[Artisan commands]
    CMD --> SV
```

### 5.2 ER diagram (main entities)
Full diagram with every table: `docs/ARCHITECTURE.md` and `docs/DATABASE.md`.

```mermaid
erDiagram
    USERS ||--o{ ORDERS : places
    USERS ||--o{ ENQUIRIES : submits
    ENQUIRIES ||--o{ STYLES : has
    STYLES ||--o| COSTINGS : priced_by
    COSTINGS ||--o{ COSTING_ITEMS : made_of
    STYLES ||--o{ SAMPLES : sampled_by
    ENQUIRIES ||--o{ QUOTATIONS : answered_by
    QUOTATIONS ||--o{ QUOTATION_ITEMS : lists
    QUOTATIONS |o--o| ORDERS : converts_to
    ORDERS ||--o{ ORDER_ITEMS : contains
    PRODUCTS ||--o{ ORDER_ITEMS : referenced_by
    SUPPLIERS ||--o{ ORDERS : factory_for
    ORDERS ||--o{ PRODUCTION_ENTRIES : tracked_by
    ORDERS ||--o{ DELIVERIES : shipped_by
    ORDERS ||--o{ INVOICES : billed_by
    INVOICES ||--o{ INVOICE_ITEMS : lists
    INVOICES ||--o{ PAYMENTS : paid_by
    SUPPLIERS ||--o{ PURCHASE_ORDERS : supplies
    PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_ITEMS : lists
```

### 5.3 Database schema
37 tables created by 27 migration files. The list, indexes, foreign-key behavior and the encrypted columns
are in `docs/DATABASE.md`. Money columns are `DECIMAL(12,2)`; PHP handles them as integer paisa through
`App\Support\Money`. Order-related foreign keys use `RESTRICT` on delete so history cannot vanish.

### 5.4 Data dictionary (main tables)

**users**

| Field | Type | Description |
|---|---|---|
| id | BIGINT UNSIGNED PK | User ID |
| name | VARCHAR(120) | Full name |
| email | VARCHAR(255) UNIQUE | Login e-mail |
| username | VARCHAR(40) UNIQUE | Username |
| phone | TEXT | Phone number, encrypted |
| phone_index | CHAR(64) | HMAC blind index so a phone can be looked up without decrypting |
| role | VARCHAR(20) | `owner_admin`, `admin`, `staff`, `customer` |
| password | VARCHAR(255) | Hashed password |
| email_verified_at | TIMESTAMP NULL | Set after OTP verification |
| is_active | BOOLEAN | Disabled accounts cannot use the system |
| must_change_password | BOOLEAN | Forces a password change at next login |
| deleted_at | TIMESTAMP NULL | Soft delete |

**orders**

| Field | Type | Description |
|---|---|---|
| id | BIGINT PK | Order ID |
| order_number | VARCHAR(20) UNIQUE | Number like `BC-YYYY-00001` from `SequenceAllocator` |
| customer_id | FK → users | Buyer (RESTRICT on delete) |
| customer_name | VARCHAR(120) | Name copy at order time |
| delivery_address | TEXT | Encrypted |
| contact_number | TEXT | Encrypted |
| contact_index | CHAR(64) | Blind index of the contact number |
| requested_date | DATE | Date the buyer asked for |
| status | VARCHAR(20) | `placed`, `in_production`, `ready`, `dispatched`, `delivered`, `cancelled` |
| factory_id | FK → suppliers NULL | Assigned factory |
| placed_at, cancelled_at, cancel_reason | TIMESTAMP / VARCHAR | Lifecycle data |

**order_items**

| Field | Type | Description |
|---|---|---|
| order_id | FK → orders | Parent order |
| product_id | FK → products | Product (RESTRICT) |
| sku, product_name | VARCHAR | Copy at order time |
| unit_price | DECIMAL(12,2) | Price per piece at order time |
| quantity | INT UNSIGNED | Pieces |
| variant, color | VARCHAR NULL | Optional details |
| size_breakdown | JSON NULL | Quantity per size |
| specifications | TEXT NULL | Free text |

**enquiries / styles / costings / costing_items / quotations / quotation_items / samples**

| Table.Field | Type | Description |
|---|---|---|
| enquiries.enquiry_number | VARCHAR(20) UNIQUE | `ENQ-YYYY-NNNN` |
| enquiries.status | VARCHAR(15) | `new`, `in_review`, `quoted`, `accepted`, `converted`, `closed` |
| enquiries.description | TEXT | Encrypted |
| styles.garment_type, quantity, target_price | VARCHAR / INT / DECIMAL | One garment style requested |
| costings.style_id | FK UNIQUE | One costing per style |
| costings.margin_percent | DECIMAL(5,2) | Mark-up on cost, 0–100 |
| costings.cost_per_piece / price_per_piece | DECIMAL(12,2) | Sum of cost lines / cost + margin (half-up) |
| costing_items.category, cost_per_piece | VARCHAR / DECIMAL | One cost line (for example fabric, trims) |
| quotations.quotation_number | VARCHAR(20) UNIQUE | `QT-YYYY-NNNN` |
| quotations.status | VARCHAR(10) | `draft`, `sent`, `accepted`, `rejected` (expired is derived) |
| quotations.valid_until | DATE | Last valid day |
| quotations.order_id | FK UNIQUE NULL | Order created from it (at most one) |
| quotation_items.style_id, quantity, unit_price, line_total | FK / INT / DECIMAL | Priced line |
| samples.sample_type, status | VARCHAR | `requested`, `in_development`, `sent`, `approved`, `rejected` |
| samples.comments | TEXT | Internal, encrypted, never shown to buyers |

**invoices / payments**

| Table.Field | Type | Description |
|---|---|---|
| invoices.invoice_number | VARCHAR(20) UNIQUE | Invoice number |
| invoices.status / payment_status | VARCHAR | `draft/issued/cancelled` and `unpaid/partial/paid` |
| invoices.subtotal, discount_amount, total, amount_paid | DECIMAL(12,2) | Amounts |
| invoices.billing_address | TEXT | Encrypted |
| payments.invoice_id | FK → invoices | Invoice paid |
| payments.amount, method, payment_date | DECIMAL / VARCHAR / DATE | One payment; rows are never updated or deleted |
| payments.notes | TEXT | Encrypted |

**activity_logs**: append-only record of who did what to which record and when. The exact columns are in
`docs/DATABASE.md`.

### 5.5 Sequence diagrams
Additional sequence diagrams are in `docs/DIAGRAMS.md`. Two key ones:

**Enquiry to order**

```mermaid
sequenceDiagram
    actor B as Buyer
    actor S as Staff
    participant W as BuyingCore
    participant DB as MySQL
    B->>W: Submit enquiry with styles
    W->>DB: Insert enquiry (new) + styles, allocate ENQ number
    S->>W: Build costing per style, add margin
    W->>DB: Save costing (price = cost + margin%)
    S->>W: Create quotation, set validity, send
    W->>DB: Quotation sent, enquiry quoted
    W-->>B: Notification
    B->>W: Accept quotation
    W->>DB: Quotation accepted, enquiry accepted
    S->>W: Convert to order
    W->>DB: BEGIN
    W->>DB: Create hidden products
    W->>DB: OrderService::place (MOQ and stock rules, ORD number)
    W->>DB: Link quotation.order_id, enquiry converted
    W->>DB: COMMIT
    W-->>B: Order placed notification
```

**Payment recording**

```mermaid
sequenceDiagram
    actor S as Staff
    participant W as BuyingCore
    participant DB as MySQL
    S->>W: POST payment for issued invoice
    W->>W: Authorize (permission:payments, policy)
    W->>DB: BEGIN, lock invoice row
    W->>DB: Reject if amount > balance
    W->>DB: Insert payment (append-only)
    W->>DB: Update amount_paid, payment_status
    W->>DB: Write activity log
    W->>DB: COMMIT
    W-->>S: Success message
```

### 5.6 Activity diagrams
See `docs/DIAGRAMS.md` (order lifecycle, enquiry lifecycle, invoice lifecycle).

---

# Chapter 6: UI/UX Design

### 6.1 Design principles
- One layout for buyers (top navigation) and one for staff (sidebar grouped by module).
- Bootstrap 5 components, consistent forms with inline validation messages and an error summary.
- Staff see only the sidebar groups they have permission for.
- Status is shown as colored badges; money is always `৳ 1,234.00`.
- Destructive actions ask for confirmation; no inline scripts (Content-Security-Policy with a nonce).

### 6.2 Wireframes and prototype
`[AUTHOR: Phase I wireframes / prototype screenshots go here. None are included in the code package.]`

### 6.3 Final UI
`[AUTHOR: insert real screenshots after the first run. Capture list and file names: docs/screenshots/README.md.]`

### 6.4 Screen descriptions
| Area | Screens |
|---|---|
| Public | Home, product list, product detail, track order, terms |
| Auth | Register, verify e-mail (OTP), login, forgot/reset password, forced password change |
| Buyer portal (`/account`) | Dashboard, orders (list/new/detail/slip), enquiries (list/new/detail), quotation detail, invoices, messages, notifications, profile |
| Staff panel (`/admin`) | Dashboard; orders; production; deliveries; invoices and payments; follow-ups; customers; products and categories; enquiries, styles, costing, samples, quotations; suppliers and purchase orders; QC; accounts and expenses; messages; reports; audit log; settings; staff |

---

# Chapter 7: Implementation

### 7.1 Technology stack
See Chapter 2 of `docs/ARCHITECTURE.md`. In short: Laravel 12 / PHP 8.2+, MySQL 8, Blade, Bootstrap 5.3.3,
Chart.js 4.4.4, vanilla JS, dompdf, PHPUnit 11.

### 7.2 Frontend
Server-rendered Blade views (96 files) with a small amount of vanilla JavaScript in `public/js` (order and
style row editors, chat widget, message polling). No inline scripts; scripts carry the CSP nonce.

### 7.3 Backend
Routes → middleware (`auth`, `active`, `password.changed`, `role`, `permission`) → controllers → Form
Requests and Policies → services → models. Services own the business rules: state transitions, stock,
numbering, totals. Selected implementation points worth quoting in the report (each can be pointed to in the code):

| Topic | Where | Idea |
|---|---|---|
| Exact money | `app/Support/Money.php` | Amounts are integers in paisa; half-up rounding once, where needed; no floats |
| Sequential numbers | `SequenceAllocator` | One atomic increment per sequence type and year is meant to give unique numbers under concurrency (not yet tested on MySQL) |
| Lock order | Services | orders → order_items → children, to avoid deadlocks |
| Append-only records | `Payment`, `PurchasePayment`, `PurchaseReceipt`, `ActivityLog` | Updating or deleting throws `LogicException` |
| Ownership | `forCustomer` scopes | A buyer asking for someone else's record gets 404, not 403 |
| Quotation conversion | `QuotationService::convert` | One transaction; reuses `OrderService::place` so every order rule applies |

### 7.4 Database
25 migration files, seeders (permissions, owner admin, optional demo data), indexes on status, date and
foreign-key columns. See `docs/DATABASE.md`.

### 7.5 Authentication
Session authentication. Registration verifies e-mail with an OTP (hashed, expiring, attempt-limited).
Login lockout is window-based, never permanent. Staff accounts are created by the owner admin with a forced
password change at first login. Details: `docs/SECURITY.md`.

### 7.6 "API" (web endpoints)
BuyingCore v1.0.0 is a server-rendered application. **It does not provide a REST API** and has no
`/api/v1/...` routes. The outline suggests API documentation; the honest equivalent is the list of web
routes (`docs/ROUTES.md`, generated from `routes/web.php`) and the few JSON endpoints used by the browser:

| Method and path | Auth | Request | Success response | Errors |
|---|---|---|---|---|
| `POST /assistant/ask` | Logged in, assistant allowed, `throttle:assistant` | `message` (1–1000 chars), optional `conversation_id` | `200 {reply, conversation_id, notice}` | `404` other user's conversation; `422` validation; `429` throttled |
| `GET /assistant/latest` | Logged in, assistant enabled | none | `200 {conversation_id}` (null if none) | `403` assistant disabled |
| `GET /assistant/conversations/{id}` | Logged in, owner | none | `200 {messages:[{role,content}]}` (last 30) | `404` not yours |
| `GET /account/messages/poll?after=N` | Customer | `after` message id | `200 {messages:[…], unread}` | `403`, `401/302` not logged in |
| `GET /admin/messages/{customer}/poll?after=N` | Staff with `messages` | `after` | `200 {messages:[{id, mine, body, …}]}` | `403`, `404` |

All state-changing requests need the CSRF token. If a REST API is required for the course, it would be a new
module (see `docs/FUTURE_WORK.md`).

### 7.7 Integrations
| Integration | Status |
|---|---|
| SMTP mail (OTP, invoice e-mail, notifications) | Implemented and tested with the array mailer; live delivery **NOT EXECUTED** |
| Gemini or Claude assistant | Optional, off by default; payloads follow public docs; live calls **NOT EXECUTED** |
| Google Maps (optional JS key) | Optional display only |
| dompdf | PDF for invoice, challan, order slip; route tests pass; visual check **NOT DONE** |
| Courier, SMS, payment gateway | Not integrated |

### 7.8 Caching and queues
Settings are cached (`Setting` model) and the cache is cleared when a setting changes. Notification classes
implement `ShouldQueue`; `QUEUE_CONNECTION=sync` or `database` is chosen at deployment (see
`docs/DEPLOYMENT_VPS.md`). Scheduled commands: ensure sequences, purge OTPs, purge unverified accounts,
reconcile invoices.

---

# Chapter 8: Testing

### 8.1 Test strategy
| Level | Tool | What it covers |
|---|---|---|
| Unit | PHPUnit | `Money`, `AmountInWords`, `PhoneNumber`, CSV and input-cleaning helpers (27 test methods) |
| Integration / feature | PHPUnit (HTTP and database, SQLite in memory) | Auth, access control, orders, workflow, documents, accounts, purchasing, QC, merchandising, assistant, communication, settings, security headers, pages (302 test methods) |
| System / UI | Manual, using the checklist in `docs/PRE_LAUNCH_CHECKLIST.md` | End-to-end flows in a browser |
| Security | PHPUnit access-control tests plus manual review | Role, permission and ownership checks; headers |
| User acceptance | Manual | `[AUTHOR: run with a real user and record result]` |

The full strategy and how to run it: `docs/TESTING.md`.

### 8.2 Test plan
Tests are grouped by feature file; each module has happy-path, validation, authorization and
state-transition cases. The access-control test iterates over a table of module routes and checks every role.
Limits to state openly: SQLite does not enforce row locks, so concurrency behavior (double payment, duplicate
numbers) needs a separate MySQL check.

### 8.3 Test cases (sample)
Format required by the outline. **Actual / Status** refers to the automated test named in the last column,
run in the build sandbox (PHPUnit 11.5, SQLite in memory). "Pass" therefore means "the automated test passed
there"; none of these was run on MySQL or by hand in a browser.

| ID | Test case | Input | Expected | Actual | Status | Automated test |
|---|---|---|---|---|---|---|
| TC-001 | Login | Valid credentials (e-mail or username) | Signed in, redirected to the role's area | As expected | Pass (SQLite) | `AuthTest::test_verified_customer_can_sign_in_with_email_or_username` |
| TC-002 | Login | Wrong password | Same generic error for known and unknown accounts | As expected | Pass (SQLite) | `AuthTest::test_wrong_password_gives_the_same_error_for_known_and_unknown_accounts` |
| TC-003 | Order below MOQ | 99 pieces | Rejected with the exact MOQ message, nothing saved | As expected | Pass (SQLite) | `OrderTest::test_an_order_below_the_moq_is_rejected_with_the_exact_message_and_nothing_is_saved` |
| TC-004 | Buyer opens another buyer's order | Other order number in the URL | 404 | As expected | Pass (SQLite) | `AccessControlTest::test_a_customer_cannot_view_another_customers_order_by_changing_the_url` |
| TC-005 | Staff without `payments` records a payment | POST payment | Refused | As expected | Pass (SQLite) | `WorkflowTest::test_payments_can_only_be_recorded_by_staff_with_the_payments_permission` |
| TC-006 | Payment above balance, zero or negative | Invalid amounts | Validation error, no payment row | As expected | Pass (SQLite) | `WorkflowTest::test_overpayment_zero_and_negative_amounts_are_rejected` |
| TC-007 | Costing price | Cost 159.75, margin 12.5% | Price 179.72 (half-up) | As expected | Pass (SQLite) | `MerchandisingTest::test_the_cost_sheet_adds_the_margin_on_cost_and_rounds_half_up` |
| TC-008 | Convert a quotation twice | Second conversion | Rejected, still one order | As expected | Pass (SQLite) | `MerchandisingTest::test_a_quotation_cannot_be_converted_twice` |
| TC-009 | Invalid order status jump | Skip a step or go backwards | Rejected | As expected | Pass (SQLite) | `OrderTest::test_status_cannot_skip_steps_or_move_backwards` |
| TC-010 | Draft quotation seen by buyer | Buyer opens a draft | 404 | As expected | Pass (SQLite) | `MerchandisingTest::test_a_draft_quotation_does_not_exist_for_the_buyer` |
| TC-011 | Change a supplier payment row | Eloquent update | Refused (append-only) | As expected | Pass (SQLite) | `PurchaseTest::test_supplier_payments_are_append_only` |
| TC-012 | Security headers | Any page | CSP with nonce, no inline script | As expected | Pass (SQLite) | `SecurityHeadersTest::test_the_csp_uses_a_nonce_and_never_allows_inline_scripts` |

`[AUTHOR: repeat the same rows by hand in a browser on your target stack and record that result separately.]`

### 8.4 Test results
Executed in a build sandbox: PHP 8.3.6, Laravel v12.69.3, PHPUnit 11.5.57, SQLite in memory. The sandbox
could not reach Packagist, so dependencies came from their GitHub sources.

| Check | Result |
|---|---|
| Full PHPUnit suite | **513 tests, 1,941 assertions, 0 failures** (114 unit + 399 feature cases, about 14 s) |
| `php -l` on every PHP file, `node --check` on the JavaScript | Passed |
| All Blade views compile (`view:cache`), `route:cache`, `config:cache` | Passed |
| `buyingcore:install` (twice), `doctor`, `schedule:list`, maintenance commands | Ran successfully on SQLite |
| Live crawl under `php artisan serve` (owner and customer, 77 GET pages) | No server error; 404s only for records absent from the demo data |
| MySQL migrations and row-lock concurrency | **Executed on MariaDB 10.11.9 only** (suite plus a parallel-process script: pass). **MySQL 8 itself not executed** |
| Browser rendering, JavaScript, PDF appearance, live SMTP, live AI calls | **Not executed** |
| Load and performance, penetration test, `composer audit` | **Not executed** |

**Defects found by the first real run (all fixed):** a name clash between `Order::factory()` and the
factory relation, a Blade directive glued to a word that crashed the guest tracking page for cancelled
orders, and a date-filter robustness issue in the accounts summary. Five further failures were mistakes in
the tests themselves. Details: `docs/TESTING.md`.

`[AUTHOR: add the date and your own run on the target stack; fix or explain every failure.]`

### 8.5 Security testing
Automated: role/permission/ownership tests, security-header tests, rate-limit tests (passing on SQLite in the sandbox).
Manual `[AUTHOR]`: try a buyer changing an order number in the URL, a staff user without a permission
opening a module URL, a forged POST without CSRF token, repeated wrong passwords, repeated OTP guesses.

### 8.6 Performance testing and considerations
**No performance measurements exist.** Do not quote numbers in the report unless you measure them.
Design choices that should help on a small server:

| Area | Consideration |
|---|---|
| Page load | Server-rendered pages, lists paginated (19 controllers use pagination), CDN for Bootstrap/Chart.js |
| Database queries | Indexes on status/date/foreign keys; N+1 queries are possible in a few lists and have not been profiled |
| Concurrent users | Row locks serialize writes on the same order or invoice; behavior under load unmeasured |
| Caching | Settings only; no page or query cache |
| Queue | Notification classes are queueable; default setup may send mail synchronously |
| Suggested measurement | Seed demo data, run a simple load tool (for example `ab` or `k6`) against the catalog, order list and order create; record median and 95th percentile |

---

# Chapter 9: Security

Full detail: `docs/SECURITY.md`.

### 9.1 Authentication
Hashed passwords with a password policy, e-mail OTP for registration, window-based login lockout, forced
password change for staff-issued credentials, inactive accounts blocked by middleware.

### 9.2 Authorization and RBAC
Four roles; staff can be granted any of 14 module permissions (`settings` and `staff` are owner-only, 16 in total). Every request passes route middleware
(`role`, `permission:a,b` any-of), then Form Request or Policy checks, then ownership scopes. Services contain
no permission logic, so callers must authorize first.

### 9.3 Data protection
Encrypted casts on addresses, phone numbers, free-text notes and internal comments; HMAC blind index for
phone lookups; money columns are `DECIMAL`; financial and audit tables are append-only. Backup of `APP_KEY`
and `BLIND_INDEX_KEY` is essential: losing them makes encrypted data unreadable.

### 9.4 Threat analysis

| Threat | Risk | Mitigation in code | Residual note |
|---|---|---|---|
| SQL injection | High | Eloquent / query builder bindings, validation | Review any raw query before changes |
| XSS | Medium | Blade `{{ }}` escaping, CSP with nonce, no inline scripts | CDN scripts have no SRI yet |
| CSRF | High | Laravel CSRF token on every state-changing form | |
| Unauthorized access | High | RBAC middleware, policies, ownership scopes returning 404 | Tested on SQLite only; re-check on MySQL |
| IDOR (changing an ID in the URL) | High | Buyer lookups by number through `forCustomer`; admin routes use `whereNumber` plus policies | |
| Brute force | Medium | Window-based login lockout, `throttle:login`, OTP attempt limits | |
| OTP abuse | Medium | Limited verifies and resends per account and IP | With `MAIL_MAILER=log` the OTP is in the log: development only |
| File upload attack | High | Not applicable: v1.0.0 has no file upload | Re-assess if uploads are added |
| Data leakage | High | Encrypted columns, buyers never load cost sheets or sample comments, drafts are 404 to buyers | Guest tracking shows coarse status by order number |
| Assistant misuse / prompt injection | Medium | Read-only tool whitelist; customer tools limited to own data; per-minute and per-day limits | Live behavior not tested |
| Tampering with financial history | High | Append-only models, activity log, `RESTRICT` foreign keys | A database admin can still change rows directly |
| Mass assignment | Medium | `forceFill` only for statuses/numbers/totals, explicit fillable lists | |

### 9.5 OWASP considerations
Mapped to OWASP Top 10 categories (access control, cryptographic failures, injection, insecure design,
security misconfiguration, identification and authentication failures, logging and monitoring failures) in
`docs/SECURITY.md`. No formal penetration test has been done.

### 9.6 Audit logging
`activity_logs` is written through `AuditLogger` for important actions (status changes, payments, settings,
staff changes, conversions). Rows cannot be updated or deleted through the application. Viewing requires
the `audit_logs` permission.

---

# Chapter 10: Deployment

Full guides: `docs/MANUAL_SETUP.md`, `docs/DEPLOYMENT_CPANEL.md`, `docs/DEPLOYMENT_VPS.md`,
`docs/PRE_LAUNCH_CHECKLIST.md`, `docs/BACKUP_RECOVERY.md`.

```mermaid
flowchart LR
    U[Users' browsers] -->|HTTPS| WS[Nginx or Apache]
    WS --> PHP[PHP-FPM + Laravel app]
    PHP --> DB[(MySQL 8)]
    PHP --> ST[(storage/ and logs)]
    PHP -->|SMTP| MAIL[Mail provider]
    CRON[cron every minute] --> PHP
    BK[Backup job] --> DB
    BK --> ST
```

| Topic | Summary |
|---|---|
| Server requirements | Section 3.4 |
| Installation | `composer install`, copy `.env`, `php artisan buyingcore:install` (twice: first generates keys, second migrates and seeds), `php artisan buyingcore:doctor` |
| Configuration | `.env`: database, mail, owner admin e-mail and initial password, optional assistant keys |
| Database setup | MySQL 8 database and user with only that database's privileges; migrations and seeders create all tables and the Owner Admin |
| Scheduler | One cron entry runs `schedule:run` |
| Backup | Database dump and `.env` (with `APP_KEY`, `BLIND_INDEX_KEY`) stored separately; restore drill described in `docs/BACKUP_RECOVERY.md` |
| Status | `[AUTHOR: state honestly whether it was deployed, where, and when. The package itself has not been deployed by the assistant.]` |

---

# Chapter 11: Phase I → Phase II

`[AUTHOR: this chapter must reflect what really happened in your course. The table is a template with the
parts the code can support; replace the Phase I column with your real Phase I deliverables.]`

### 11.1 Initial plan and final outcome

| Component | Phase I `[AUTHOR]` | Phase II (what the code contains) | Why it changed `[AUTHOR]` |
|---|---|---|---|
| UI | Prototype / wireframes | 96 Blade views, two layouts | |
| Database | Initial ERD | 37 tables, 27 migrations | Merchandising, purchasing, QC, accounts were added |
| Authentication | Design | Implemented with OTP, lockout, forced password change | |
| Order | Concept | Full workflow with status rules and stock/MOQ checks | |
| Merchandising | `[AUTHOR]` | Enquiry, styles, costing, samples, quotation, conversion | Needed to match a real buying-house flow |
| Security | Planned | Policies, encryption, CSP, throttling, append-only records | |
| Testing | Test plan | 401 test methods (513 cases) pass on SQLite; **not yet run on MySQL** | |
| Deployment | Planned | Guides for cPanel and VPS; **not yet deployed** | |

### 11.2 Project management and timeline

```mermaid
gantt
    title Project timeline (template, replace with real dates)
    dateFormat  YYYY-MM-DD
    axisFormat  %b %d
    section Phase I
    Requirement analysis      :done, p1a, 2026-01-05, 21d
    Research and related work :done, p1b, after p1a, 14d
    UI prototype              :done, p1c, after p1b, 14d
    Initial database and architecture :done, p1d, after p1c, 14d
    section Phase II
    Backend and database      :p2a, 2026-04-01, 45d
    Frontend                  :p2b, after p2a, 30d
    Integration and security  :p2c, after p2b, 21d
    Testing                   :p2d, after p2c, 21d
    Deployment                :p2e, after p2d, 7d
    Final report and demonstration :p2f, after p2e, 14d
```
`[AUTHOR: the dates above are placeholders, not facts.]`

### 11.3 Challenges
Real challenges from the build that can be discussed (each is documented in the repository):
- Keeping money exact without floats or bcmath (integer paisa and half-up rounding).
- Concurrency design (sequence allocation, lock ordering) that could only be reasoned about, not load-tested.
- Preventing information leaks between buyers (ownership scopes) and between roles (cost sheets, internal comments).
- Converting a quotation into an order atomically while reusing every order rule.
- Verifying a Laravel project without being able to run Laravel: static cross-checks and a stand-in runner were used instead, and their limits are stated.

---

# Chapter 12: Results and Discussion

`[AUTHOR: complete after the real run.]`

**What was achieved (supported by the repository):**
a single application covering the workflow from enquiry to payment; four roles with per-module permissions;
buyer portal; audit log; PDF documents; optional assistant; 20+ documents; 513 passing test cases (SQLite).

**Problems solved by design:** exact money, concurrency-safe numbering by design (untested on MySQL), tamper-resistant payments and audit trail,
one-transaction conversion of quotations, role and ownership isolation.

**What testing showed:** *to be written after execution.* Until then, only syntax, static consistency and
three pure-PHP unit areas were checked (section 8.4).

**Improvements over the initial design:** merchandising, purchasing, QC and expenses modules and the
assistant `[AUTHOR: compare with your Phase I design]`.

**Honest discussion:** the first real run did expose real defects (section 8.4), which shows why execution matters;
the same will likely happen on MySQL and in a browser. The report should show how such defects were found and fixed.

---

# Chapter 13: Limitations and Future Work

### Limitations (current)
- Tested on SQLite only; not run on MySQL 8, not load-tested, and MySQL row-lock concurrency unverified.
- dompdf cannot render Bangla and prints "BDT" in PDFs.
- No SRI on CDN assets; internet needed for Bootstrap/Chart.js.
- Terms page is a placeholder.
- Stock reservation covers stock-only products only; made-to-order items are not limited by stock.
- No courier, SMS, payment gateway, REST API, shipping/customs documents, tax/VAT, multi-currency.
- OTP appears in the log when `MAIL_MAILER=log`.
- Guest tracking by order number exposes coarse status (rate limited).
- No encryption-key rotation or blind-index rebuild command; no purchase-order reconcile command.
- Some list pages may have N+1 queries.

### Future work
Full list with priorities: `docs/FUTURE_WORK.md`. Highlights: shipping documents (packing list, BL, LC),
REST API with tokens, SMS, Bangla-capable PDF fonts, reservation of stock, bundled front-end assets with
SRI, key-rotation tooling, dashboards for lead time and on-time delivery, a Data Engineering extension
(warehouse export and reporting layer), mobile app.

---

# Chapter 14: Project Demonstration Plan

Estimated 15–20 minutes. Prepare with `SEED_DEMO_DATA=true`, a clean browser profile, and mail set to a real
SMTP account or a mail catcher. `[AUTHOR: rehearse once and adjust timings.]`

| Step | Minutes | Show | Role |
|---|---|---|---|
| 1 | 1 | Public catalog and order tracking | Guest |
| 2 | 2 | Register, OTP verify, log in | Buyer |
| 3 | 2 | Submit an enquiry with two styles | Buyer |
| 4 | 3 | Review enquiry, build costing with margin, add a sample | Merchandiser |
| 5 | 2 | Send quotation; buyer accepts | Merchandiser / Buyer |
| 6 | 2 | Convert to order, assign factory | Merchandiser |
| 7 | 2 | Production entry, QC inspection, delivery and challan PDF | Staff |
| 8 | 2 | Invoice, issue, payment, payment status change | Accounts |
| 9 | 1 | Dashboard, a report, CSV export | Admin |
| 10 | 1 | Staff permissions: a limited user cannot open a module | Owner admin |
| 11 | 1 | Audit log of the whole flow | Owner admin |
| 12 | 1 | Assistant question (only if configured) | Buyer / Admin |

**Fallbacks:** keep screenshots or a short screen recording for every step in case of network or mail failure.

---

# Chapter 15: Conclusion

`[AUTHOR: write in your own words after the real run.]` Points the code supports: the project turns the
buying-house workflow into one web application with controlled access, a traceable price from cost sheet to
order to invoice, and an audit trail. Learning outcomes may include Laravel architecture, relational design,
security thinking, test-first thinking and documentation. The honest overall result depends on the first
real execution, which this package has not yet had.

---

# References

`[AUTHOR: verify every item, and add the access date for each web page.]`

1. Laravel Documentation, version 12.x. https://laravel.com/docs/12.x
2. PHP Manual. https://www.php.net/manual/en/
3. MySQL 8.0 Reference Manual. https://dev.mysql.com/doc/refman/8.0/en/
4. PHPUnit Documentation. https://docs.phpunit.de/
5. Bootstrap 5.3 Documentation. https://getbootstrap.com/docs/5.3/
6. Chart.js Documentation. https://www.chartjs.org/docs/
7. barryvdh/laravel-dompdf. https://github.com/barryvdh/laravel-dompdf
8. OWASP Top 10. https://owasp.org/www-project-top-ten/
9. OWASP Application Security Verification Standard. https://owasp.org/www-project-application-security-verification-standard/
10. Sommerville, I., *Software Engineering* (10th ed.), Pearson, 2016.
11. Pressman, R. S., Maxim, B., *Software Engineering: A Practitioner's Approach* (9th ed.), McGraw-Hill, 2019.
12. IEEE Std 830-1998, *Recommended Practice for Software Requirements Specifications* (superseded by ISO/IEC/IEEE 29148:2018).
13. `[AUTHOR: academic papers and industry sources on garments ERP / buying-house operations that you actually read]`

---

# Appendices

| Appendix | Where |
|---|---|
| A: Web routes and JSON endpoints | `docs/ROUTES.md` (generated), section 7.6 |
| B: Database schema | `docs/DATABASE.md`, `database/migrations/` |
| C: Test cases | `tests/`, section 8.3, `docs/TESTING.md` |
| D: Screenshots | `docs/screenshots/README.md` (capture list); images to be added by the author |
| E: User manual | `docs/USER_MANUAL.md`, `docs/ADMIN_MANUAL.md` |
| F: Sample reports | `[AUTHOR: export from the Reports module and the order CSV after the first run]` |
| G: Installation guide | `README.md`, `docs/MANUAL_SETUP.md`, deployment guides |
| H: Assumptions | `docs/ASSUMPTIONS.md` |
| I: Diagrams | `docs/DIAGRAMS.md`, `docs/ARCHITECTURE.md` |
| J: Build and verification status | `docs/BUILD_STATUS.md` |

# BuyingCore Diagrams

All diagrams are Mermaid, so they render on GitHub, GitLab, VS Code (with a Mermaid extension) and most
Markdown viewers. They describe the **code as written** (status values and transitions are copied from the
model constants and services). The application boots and its test suite passes on SQLite; MySQL and browser checks are still open (see `docs/BUILD_STATUS.md`).

To put a diagram in a Word report, render it at https://mermaid.live (paste the code, export PNG or SVG)
or use `npx @mermaid-js/mermaid-cli -i diagram.mmd -o diagram.png`.

Contents

1. Use case diagrams
2. Context and data-flow diagrams (see also `docs/ACADEMIC_PROJECT.md`, Chapter 4)
3. State diagrams (lifecycles)
4. Activity diagrams
5. Sequence diagrams
6. Architecture and request pipeline
7. Deployment diagram
8. Entity-relationship diagram (summary; full ERD in `docs/ARCHITECTURE.md`)

---

## 1. Use case diagrams

### 1.1 Roles and their areas

```mermaid
flowchart LR
    GUEST([Guest])
    CUST([Customer / buyer])
    STAFF([Staff: granted modules only])
    ADMIN([Admin: every module except settings and staff])
    OWNER([Owner Admin: everything])

    GUEST --- G1(Browse catalog)
    GUEST --- G2(Track order status by number or code)

    CUST --- C1(Register, verify OTP, log in)
    CUST --- C2(Submit and withdraw enquiries)
    CUST --- C3(View and answer quotations)
    CUST --- C4(Place, view, cancel own order while placed)
    CUST --- C5(View invoices, download PDFs and challans)
    CUST --- C6(Message the house, read notifications)
    CUST --- C7(Edit profile)

    STAFF --- S1(Modules by permission)
    ADMIN --- S1
    OWNER --- S1
    OWNER --- O1(Create staff, set permissions, reset passwords)
    OWNER --- O2(Change settings)
```

### 1.2 Staff modules (permission → what it opens)

```mermaid
flowchart TB
    subgraph Modules
      M1[orders<br/>orders, status, cancel, factory, bulk status, CSV export]
      M2[production<br/>production entries per order line]
      M3[deliveries<br/>deliveries, challan, status]
      M4[invoices<br/>draft, issue, cancel, e-mail, PDF]
      M5[payments<br/>record customer payments]
      M6[customers<br/>list, view, activate / deactivate]
      M7[products<br/>products, categories, stock adjustment]
      M8[merchandising<br/>enquiries, styles, costing, samples, quotations]
      M9[suppliers<br/>suppliers, purchase orders]
      M10[qc<br/>inspections]
      M11[accounts<br/>expenses, accounts summary]
      M12[messages<br/>customer threads]
      M13[reports]
      M14[audit_logs]
      M15[settings: owner only]
      M16[staff: owner only]
    end
    FU[Follow-ups: needs orders OR invoices]
    CONV[Convert quotation to order: needs merchandising AND orders]
```

---

## 2. Context and data-flow diagrams

The context diagram and DFD levels 0 and 1 are in `docs/ACADEMIC_PROJECT.md`, Chapter 4. System context for
developers is in `docs/ARCHITECTURE.md`, section 1.

---

## 3. State diagrams (lifecycles)

### 3.1 Order (`Order::TRANSITIONS`)

```mermaid
stateDiagram-v2
    [*] --> placed
    placed --> in_production
    placed --> cancelled
    in_production --> ready
    in_production --> cancelled
    ready --> dispatched
    dispatched --> delivered
    delivered --> [*]
    cancelled --> [*]
```

A customer may cancel only from `placed`. Staff may cancel from `placed` or `in_production`.
Forward moves must agree with the recorded production and delivery facts.

### 3.2 Enquiry

```mermaid
stateDiagram-v2
    [*] --> new
    new --> in_review: staff marks in review
    new --> closed: closed with a reason (or withdrawn by buyer)
    in_review --> quoted: quotation sent
    in_review --> closed
    quoted --> accepted: quotation accepted
    quoted --> in_review: quotation rejected
    quoted --> closed: any sent quotation is set to rejected
    accepted --> converted: converted to order
    accepted --> closed
    converted --> [*]
    closed --> [*]
```

Editable only while `new` or `in_review`. Closing needs a reason, is refused once the enquiry is `converted` or
already `closed`, and marks any sent quotation as rejected (`EnquiryService::close`). See `QuotationService` for the
send/decide guards.

### 3.3 Quotation

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> sent: send (buyer notified)
    sent --> accepted
    sent --> rejected
    accepted --> [*]: order_id set on conversion
    rejected --> [*]
    note right of sent
        "Expired" is derived from valid_until
        and is never stored.
        One sent quotation per enquiry at a time.
    end note
```

### 3.4 Sample (`SampleService::TRANSITIONS`)

```mermaid
stateDiagram-v2
    [*] --> requested
    requested --> in_development
    requested --> sent
    in_development --> sent
    sent --> approved
    sent --> rejected
    approved --> [*]
    rejected --> [*]
```

### 3.5 Delivery (`Delivery::TRANSITIONS`)

```mermaid
stateDiagram-v2
    [*] --> pending_dispatch
    pending_dispatch --> in_transit
    pending_dispatch --> delayed
    in_transit --> out_for_delivery
    in_transit --> delivered
    in_transit --> delayed
    out_for_delivery --> delivered
    out_for_delivery --> delayed
    delayed --> in_transit
    delayed --> out_for_delivery
    delayed --> delivered
    delivered --> [*]
```

### 3.6 Invoice

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> issued: issue (immutable from here)
    draft --> cancelled: reason required
    issued --> cancelled: reason required, only with no payments recorded
    state issued {
        [*] --> unpaid
        unpaid --> partial: payment < balance
        partial --> partial: payment < balance
        unpaid --> paid: payment = balance
        partial --> paid: payment = balance
    }
```

`overdue` is derived (issued, balance above zero, due date passed) and is never stored. Payments are
append-only and may not exceed the outstanding balance.

### 3.7 Purchase order

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> ordered: place (lines frozen)
    draft --> cancelled
    ordered --> partially_received
    ordered --> received
    partially_received --> received
    ordered --> cancelled: refused once received or paid
    received --> [*]
    cancelled --> [*]
```

---

## 4. Activity diagrams

### 4.1 Customer order, end to end

```mermaid
flowchart TD
    A([Start]) --> B[Buyer logs in]
    B --> C[Choose products and quantities]
    C --> D{Total quantity at or above MOQ?}
    D -- no --> E[Show MOQ message] --> C
    D -- yes --> F[Enter delivery address and contact]
    F --> G[Submit order]
    G --> H[(Order placed, number allocated, stock movements written)]
    H --> I[Staff assigns factory]
    I --> J[Staff records production]
    J --> K[QC inspection recorded: passed, failed or hold; informational, does not block status]
    K --> M[Order marked ready when production facts allow]
    M --> N[Delivery created, challan generated]
    N --> O[Delivery status updates until delivered]
    O --> P[Invoice drafted from delivered goods, issued]
    P --> Q[Payments recorded]
    Q --> R{Fully paid?}
    R -- no --> S[Follow-up task for overdue invoice] --> Q
    R -- yes --> T([End])
```

### 4.2 Enquiry to order (merchandising)

```mermaid
flowchart TD
    A([Buyer or staff submits enquiry]) --> B[Enquiry new, ENQ number]
    B --> C[Staff marks in review]
    C --> D[Add or edit styles]
    D --> E[Build cost sheet per style: cost lines + margin %]
    E --> F{Sample needed?}
    F -- yes --> G[Create sample, track requested to approved or rejected]
    F -- no --> H
    G --> H[Create quotation draft]
    H --> I[Set validity and send]
    I --> J{Answer}
    J -- rejected --> C
    J -- accepted --> K[Staff with orders permission converts]
    J -- no answer and date passes --> X[Shown as expired]
    K --> L[Hidden products created]
    L --> M[OrderService::place, MOQ applies]
    M --> N{Success?}
    N -- no --> O[Roll back everything, show error]
    N -- yes --> P[Order created, quotation linked, enquiry converted]
    P --> Q[Factory auto-assigned if one factory for all styles]
    Q --> R([End])
```

### 4.3 Registration with OTP

```mermaid
flowchart TD
    A([Visitor opens Register]) --> B[Fill form, accept terms]
    B --> C{Valid and not throttled?}
    C -- no --> B
    C -- yes --> D[Create unverified account, store user id in session]
    D --> E[Send OTP by e-mail]
    E --> F[Enter code]
    F --> G{Code valid, not expired, attempts left?}
    G -- no, attempts left --> F
    G -- no, locked --> H[Wait or resend after 60 s] --> F
    G -- yes --> I[Mark e-mail verified, log in]
    I --> J([Customer dashboard])
```

### 4.4 Staff access check on every admin request

```mermaid
flowchart TD
    A[Request to /admin/...] --> B{Logged in and active?}
    B -- no --> X1[Redirect to login or 403]
    B -- yes --> C{Must change password?}
    C -- yes --> X2[Redirect to password change]
    C -- no --> D{Role owner_admin, admin or staff?}
    D -- no --> X3[403]
    D -- yes --> E{Has permission for module?}
    E -- no --> X3
    E -- yes --> F[Form Request authorize and validate]
    F --> G[Policy or Gate]
    G --> H[Service does the work in a transaction]
    H --> I[Audit log written]
    I --> J[Response]
```

---

## 5. Sequence diagrams

### 5.1 Registration and OTP

```mermaid
sequenceDiagram
    actor V as Visitor
    participant W as RegisterController / OtpController
    participant O as OtpService
    participant DB as MySQL
    participant M as Mail
    V->>W: POST /register
    W->>DB: create user (unverified)
    W->>W: PendingOtp stores user id in session
    W->>O: issue(user)
    O->>DB: store HMAC of code, expiry
    O->>M: send code (synchronously)
    V->>W: POST /verify-email (code)
    W->>O: verify(session user, code)
    O->>DB: lock OTP row, check hash, expiry, attempts
    O-->>W: ok
    W->>DB: set email_verified_at
    W-->>V: logged in, redirect to /account
```

### 5.2 Place an order

```mermaid
sequenceDiagram
    actor C as Customer
    participant R as OrderController + Form Request
    participant S as OrderService
    participant DB as MySQL
    participant N as Notifier
    C->>R: POST /account/orders
    R->>R: authorize, validate, throttle:order-submit
    R->>S: place(customer, data)
    S->>DB: BEGIN
    S->>DB: lock products, check MOQ and stock
    S->>DB: allocate order number (SequenceAllocator)
    S->>DB: insert order, items, inventory movements
    S->>DB: write activity log
    S->>DB: COMMIT
    S->>N: order placed
    N-->>C: notification
    R-->>C: redirect to order page
```

### 5.3 Quotation conversion

```mermaid
sequenceDiagram
    actor S as Staff
    participant R as Admin QuotationController
    participant Q as QuotationService
    participant O as OrderService
    participant DB as MySQL
    S->>R: POST /admin/quotations/{id}/convert
    R->>R: permission:merchandising AND permission:orders
    R->>Q: convertToOrder(quotation, actor)
    Q->>DB: BEGIN, lock quotation and enquiry
    Q->>Q: check accepted, not yet converted
    Q->>DB: create hidden product per quoted style
    Q->>O: place(customer, lines)
    O->>DB: MOQ, numbering, order and items
    alt any rule fails
        O-->>Q: ValidationException
        Q->>DB: ROLLBACK
        Q-->>R: error shown to staff
    else success
        Q->>DB: set quotation.order_id, enquiry converted
        Q->>DB: assign factory if all styles share one
        Q->>DB: COMMIT
        Q-->>R: order
    end
```

### 5.4 Customer answers a quotation

```mermaid
sequenceDiagram
    actor B as Buyer
    participant R as Customer QuotationController
    participant Q as QuotationService
    participant DB as MySQL
    B->>R: GET /account/quotations/{number}
    R->>DB: visibleToCustomer scope (drafts and other buyers' records: 404)
    R-->>B: quotation page (no cost sheet data loaded)
    B->>R: POST /account/quotations/{number}/decide (accept or reject)
    R->>Q: decide(quotation, decision, source=portal)
    Q->>DB: BEGIN, lock, check sent and not expired
    Q->>DB: update quotation and enquiry status
    Q->>DB: COMMIT
    R-->>B: redirect with message
```

### 5.5 Record a payment

```mermaid
sequenceDiagram
    actor S as Accounts staff
    participant R as PaymentController
    participant I as InvoiceService
    participant DB as MySQL
    S->>R: POST /admin/invoices/{id}/payments
    R->>R: permission:payments, Form Request, Policy
    R->>I: recordPayment(invoice, data)
    I->>DB: BEGIN, lock invoice
    I->>I: reject if invoice not issued or amount above balance
    I->>DB: insert payment (append-only)
    I->>DB: update amount_paid and payment_status
    I->>DB: activity log
    I->>DB: COMMIT
    R-->>S: success
```

### 5.6 Assistant question

```mermaid
sequenceDiagram
    actor U as User
    participant C as AssistantController
    participant A as AssistantService
    participant L as Provider (Gemini or Claude)
    participant T as Read-only tools
    participant DB as MySQL
    U->>C: POST /assistant/ask (message)
    C->>C: Gate use-assistant, throttle per minute and per day
    C->>A: ask(user, conversation, message)
    alt provider enabled and key set
        A->>L: message + whitelisted tool list for this audience
        L-->>A: tool call
        A->>T: execute (re-checks audience and permission)
        T->>DB: read-only query scoped to the user
        T-->>A: result without free-text fields
        A->>L: tool result
        L-->>A: answer
    else no key or provider fails
        A->>A: keyword fallback picks a tool
        A->>T: execute
    end
    A->>DB: store messages (plain text)
    A-->>C: reply
    C-->>U: JSON {reply, conversation_id, notice}
```

### 5.7 Guest tracking

```mermaid
sequenceDiagram
    actor G as Guest
    participant T as TrackingController
    participant DB as MySQL
    G->>T: GET /track?code=...
    T->>T: throttle:tracking-lookup (per IP)
    T->>DB: find by tracking code or order number
    alt guest
        T-->>G: coarse status only
    else owner or staff
        T-->>G: status plus map or fallback
    end
```

---

## 6. Architecture and request pipeline

```mermaid
flowchart TB
    B[Browser] --> MW1[Web middleware: session, AuthenticateSession, SecurityHeaders / CSP]
    MW1 --> MW2[Route middleware: auth, active, password.changed, role, permission, throttle]
    MW2 --> CT[Controller]
    CT --> FR[Form Request: authorize + validate]
    CT --> PL[Policy / Gate]
    CT --> SV[Service]
    SV --> TX[(DB transaction + row locks)]
    SV --> AL[AuditLogger]
    SV --> NF[Notifier]
    TX --> DB[(MySQL)]
    AL --> DB
    NF --> MAIL[Mail and database notifications]
    CT --> VW[Blade view]
```

---

## 7. Deployment diagram

```mermaid
flowchart LR
    subgraph Client
      BR[Browser]
    end
    subgraph Host[Shared host or VPS]
      WS[Apache or Nginx, HTTPS]
      PHP[PHP 8.2+ app: Laravel 12]
      CR[cron: schedule:run every minute]
      ST[(storage/, logs, .env)]
    end
    subgraph Data
      DB[(MySQL 8)]
      BK[(Backups: DB dump + keys)]
    end
    subgraph External[Optional external services]
      SMTP[SMTP provider]
      LLM[Gemini or Claude API]
      GM[Google Maps JS]
      CDN[jsDelivr: Bootstrap, Chart.js]
    end
    BR -->|HTTPS| WS --> PHP
    BR --> CDN
    BR -.-> GM
    PHP --> DB
    PHP --> ST
    PHP --> SMTP
    PHP -.-> LLM
    CR --> PHP
    DB --> BK
    ST --> BK
```

Scheduled commands: `buyingcore:ensure-sequences` (00:10), `buyingcore:reconcile-invoices` (01:00),
`buyingcore:purge-otp` (02:00), `buyingcore:purge-unverified` (Sunday 02:30).

---

## 8. Entity-relationship diagram (summary)

Sales and merchandising spine. The full diagram (messages, assistant, purchasing, QC, expenses, sequences,
permissions) is in `docs/ARCHITECTURE.md`; column lists are in `docs/DATABASE.md`.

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
    STYLES ||--o{ QUOTATION_ITEMS : quoted_as
    QUOTATIONS |o--o| ORDERS : converts_to
    ORDERS ||--o{ ORDER_ITEMS : contains
    PRODUCTS ||--o{ ORDER_ITEMS : referenced_by
    SUPPLIERS |o--o{ ORDERS : factory_for
    SUPPLIERS |o--o{ COSTINGS : quoted_factory
    SUPPLIERS |o--o{ SAMPLES : makes
    ORDERS ||--o{ PRODUCTION_ENTRIES : tracked_by
    ORDERS ||--o{ DELIVERIES : shipped_by
    ORDERS ||--o{ INVOICES : billed_by
    INVOICES ||--o{ INVOICE_ITEMS : lists
    INVOICES ||--o{ PAYMENTS : paid_by
    SUPPLIERS ||--o{ PURCHASE_ORDERS : supplies
    PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_ITEMS : lists
```

---

## Accuracy notes

- State diagrams are summaries. Where a rule is subtle, the service code is the authority.
- In diagram 4.1 the QC step is shown in sequence for readability; in the code a QC inspection is a separate
  record and does not by itself change the order status. Whether it blocks `ready` is a business decision
  not enforced in v1.0.0.
- Method names in sequence diagrams (`recordPayment`, `convertToOrder`, `decide`, `issue`) are shorthand for
  the service calls; check the service classes for the exact signatures.

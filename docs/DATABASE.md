# BuyingCore: Database

MySQL 8 (utf8mb4). 37 application tables created by 25 migration files in `database/migrations`. Money is `DECIMAL(12,2)` in BDT.
Status: schema written and cross-checked against the models by script; the migrations were **run on SQLite** (all tables created, seeders and the test suite pass) but **not on MySQL 8**, so MySQL-specific behaviour such as strict mode, collation and row locks is unverified.

## Entity relationships

```mermaid
erDiagram
    users ||--o{ user_permissions : has
    users ||--o{ otp_codes : has
    users ||--o{ orders : "places (customer_id)"
    users ||--o{ messages : "thread (customer_id)"
    users ||--o{ assistant_conversations : has
    categories ||--o{ products : groups
    products ||--o{ inventory_movements : "stock ledger"
    products ||--o{ order_items : "snapshot source"
    orders ||--|{ order_items : has
    orders ||--o{ production_entries : has
    order_items ||--o{ production_entries : "per line"
    orders ||--o{ deliveries : has
    deliveries ||--|{ delivery_items : has
    order_items ||--o{ delivery_items : "per line"
    orders ||--o{ invoices : has
    invoices ||--|{ invoice_items : has
    delivery_items ||--o{ invoice_items : "billed from"
    invoices ||--o{ payments : "append-only"
    orders ||--o{ follow_up_tasks : has
    assistant_conversations ||--o{ assistant_messages : has
    suppliers ||--o{ purchase_orders : supplies
    orders |o--o{ purchase_orders : "optional link"
    purchase_orders ||--|{ purchase_order_items : has
    purchase_order_items ||--o{ purchase_receipts : "append-only"
    purchase_orders ||--o{ purchase_payments : "append-only"
    orders ||--o{ qc_inspections : inspected
    order_items |o--o{ qc_inspections : "optional line"
    suppliers |o--o{ expenses : "optional"
    orders |o--o{ expenses : "optional"
    users ||--o{ enquiries : "asks (customer_id)"
    enquiries ||--|{ styles : lists
    styles ||--o| costings : "cost sheet (unique)"
    costings ||--|{ costing_items : has
    styles ||--o{ samples : tracked
    enquiries ||--o{ quotations : has
    quotations ||--|{ quotation_items : has
    styles ||--o{ quotation_items : "quoted"
    quotations |o--o| orders : "order_id (unique)"
    suppliers |o--o{ orders : "factory_id"
    suppliers |o--o{ costings : "planned factory"
    suppliers |o--o{ samples : "making factory"
    users ||--o{ activity_logs : acts
```

Not drawn: `settings` (key/value), `number_sequences` (type, year, last_value), `notifications` (Laravel database notifications), `password_reset_tokens`.

## Tables by area

| Area | Tables |
|---|---|
| Accounts | `users`, `user_permissions`, `otp_codes`, `password_reset_tokens` |
| Configuration | `settings`, `number_sequences` |
| Catalogue and stock | `categories`, `products`, `inventory_movements` |
| Orders | `orders`, `order_items`, `production_entries`, `deliveries`, `delivery_items` |
| Billing | `invoices`, `invoice_items`, `payments` |
| Communication | `messages`, `notifications`, `follow_up_tasks` |
| Assistant | `assistant_conversations`, `assistant_messages` |
| Audit | `activity_logs` |
| Purchasing | `suppliers`, `purchase_orders`, `purchase_order_items`, `purchase_receipts`, `purchase_payments` |
| Supplier portal and stock | `users.supplier_id`, `purchase_orders.promised_date` and confirmation columns, `materials`, `material_movements` |
| Quality and money | `qc_inspections` (AQL columns), `qc_defects`, `expenses`; factories: `factory_certificates` and capacity columns on `suppliers` |
| Merchandising | `enquiries`, `styles`, `costings`, `costing_items`, `quotations`, `quotation_items`, `samples` |

Merchandising notes: `suppliers.type` is `material` or `factory`; `orders.factory_id` is nullable; `products.is_listed` is false for buyer-specific styles created from quotations. Numbers `ENQ-YYYY-0001` and `QT-YYYY-0001` use the `enquiry` and `quotation` rows of `number_sequences`. `enquiries.description`, `costings.notes`, `quotations.notes` and `samples.comments` are encrypted.

## Rules enforced in the database

- `payments.reverses_payment_id` (nullable, unique, self-reference): a reversal is a new negative row that points at the payment it cancels; the original is never updated.
- Foreign keys use `restrictOnDelete` where history must survive (payments, receipts, purchase payments, inspections) and `nullOnDelete` for "who did it" columns.
- Unique: order, invoice, challan and PO numbers; `(type, year)` in `number_sequences`; `(user_id, permission)`; delivery tracking codes.
- Amounts that must never be float use `DECIMAL(12,2)`; the code reads them as strings and adds them with `App\Support\Money`.

## Rules enforced in the application (not the database)

- **Append-only** tables (`payments`, `purchase_payments`, `purchase_receipts`) throw `LogicException` on update or delete from Eloquent. A direct SQL statement can still change them, so use a restricted database user and keep backups.
- **Immutable** after issue: invoices (only payment bookkeeping and cancellation). **Void, never edit:** `expenses`. **No edit route:** `qc_inspections`.
- Cached figures (`invoices.amount_paid`, `purchase_orders.amount_paid`, `payment_status`) are derived from the payment tables; `buyingcore:reconcile-invoices` re-derives invoices nightly. There is no matching nightly job for purchase orders yet (listed in FUTURE_WORK).

## Encrypted columns (Laravel `encrypted` cast, APP_KEY)

`users.phone`, `orders` and `deliveries` contact number and delivery address, `invoices.billing_address`, `payments.notes`, `messages.body`, `suppliers.phone/address/notes`, `purchase_orders.notes`, `purchase_payments.notes`, `qc_inspections.remarks`, `enquiries.description`, `costings.notes`, `quotations.notes`, `samples.comments`. **Not encrypted:** `assistant_messages.content` (stored as plain text; the tests rely on it), names, emails, totals. Encrypted values cannot be searched or sorted in SQL; phone lookup uses an HMAC blind index (`BLIND_INDEX_KEY`). **Losing APP_KEY makes these columns unreadable.**

## Stock ledger

`inventory_movements.type` is `production_in`, `delivery_out` or `adjustment`; stock on hand is the sum of movements per product. Raw-material purchasing does **not** touch this ledger.

## Number sequences

One row per `(type, year)` for `order`, `invoice`, `challan`, `purchase_order`. The seeder pre-creates this year and next year; `buyingcore:ensure-sequences` repeats that daily without resetting counters.

## `ta_milestones` (Time & Action)

| Column | Notes |
|---|---|
| `order_id` | FK to orders, cascade on delete |
| `name` | up to 100 characters |
| `planned_date`, `completed_on` | dates; `completed_on` is NULL while open |
| `completed_by`, `responsible_id`, `created_by` | FKs to users, set to NULL if the user is deleted |
| `notes` | up to 255 characters, plain text |
| `last_alerted_on` | last day an alert mentioned it |

Indexes: `(order_id, planned_date)`, `(completed_on, planned_date)`, `responsible_id`.


## Export and commercial tables

| Table | Notes |
|---|---|
| `export_lcs` | `lc_number` unique; `kind` master_lc or sales_contract; `customer_id`; `currency`; `amount` DECIMAL(14,2); `tolerance_percent`; issue, latest shipment and expiry dates; `payment_terms`, `usance_days`; `status` open/closed/cancelled; `notes` encrypted |
| `back_to_back_lcs` | `export_lc_id` FK; `supplier_id`; same currency as its master; `status` open/settled/cancelled; `settled_on` |
| `export_shipments` | `shipment_number` and `invoice_number` unique (invoice number is empty while a draft); `export_lc_id`, `customer_id`, optional `order_id`; parties, ports, incoterm, freight term; `currency`, `exchange_rate` DECIMAL(10,4), `subtotal`, `freight_amount`, `insurance_amount`, `total`; booking, vessel, voyage, EXP and B/L fields; `status` draft/issued/shipped/cancelled |
| `export_shipment_lines` | unique (shipment, style, colour); `quantity`, `unit_price`, `amount` |
| `export_packing_rows` | carton range, style, colour, `sizes` JSON, pieces per carton, net and gross grams per carton, carton size in whole cm |

Number sequences added: `shipment` (SHP-yyyy-nnnn) and `export_invoice` (CI-yyyy-nnnn).

## Tech pack and BOM tables

| Table | Notes |
|---|---|
| `style_bom_lines` | `style_id` FK (cascade); `category` (fabric, trims, accessories, packaging); `description`; `unit`; `consumption` DECIMAL(10,4) per piece; `wastage_percent` DECIMAL(5,2); `unit_price` DECIMAL(12,4) BDT. The cost per piece is computed, not stored |
| `style_files` | `style_id` FK (cascade); `kind`; `original_name` (cleaned label); `stored_path` unique (random name on the private disk); `mime`; `size_bytes`; `sha256`; `uploaded_by` FK (set NULL) |

## SMS and online payment tables
- `users.sms_opt_in` (boolean). `sms_logs` (user_id, kind, outcome, created_at; no number or text).
- `gateway_payments`: one row per online attempt (invoice_id, user_id, unique tran_id, amount, status initiated/paid/failed/cancelled/review, val_id, card_type, risk_level, payment_id, note, completed_at).

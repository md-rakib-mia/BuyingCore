# BuyingCore: Assumptions and Policies

Version 1.0.0. Every material assumption made where the specification was silent or ambiguous.
Status: design decisions. The automated tests that encode them pass on SQLite (see `docs/TESTING.md`); they have not been checked against MySQL or by a business user.

## Ordering and MOQ
- The default MOQ is 100 pieces and is editable in Settings (`default_moq`); `config/buyingcore.php` is only the fallback.
- **MOQ is applied per order line** (each product/variant line must be at least the MOQ). Orders may contain several lines.
- Size/colour breakdowns are stored on the line; their quantities must sum to the line quantity.
- A product is orderable when it is active and either flagged made-to-order or has positive stock on hand.
- Order lines snapshot product name, SKU, unit price, and specifications at submission time.

## Numbering
- Order numbers `BC-YYYY-00001`, invoice numbers `INV-YYYY-0001`, challan numbers `CH-YYYY-0001` and purchase order numbers `PO-YYYY-0001` restart each calendar year (Asia/Dhaka).
- Sequences live in a `number_sequences` table (one row per type and year), incremented under a row lock inside a transaction. Unique indexes on the final numbers are the backstop.
- Gaps may occur if a transaction rolls back after allocation. Numbers are unique, not guaranteed gapless.

## Money and rounding
- All money is `DECIMAL(12,2)` in BDT. Calculations use exact integer arithmetic on paisa (`App\Support\Money`); floats and the bcmath extension are not used. The largest accepted amount is ৳9,999,999,999.99.
- A percentage discount is computed on the invoice subtotal and rounded half-up to 2 decimals. A fixed discount is entered in BDT.
- Discount may not exceed the subtotal. Total = subtotal - discount.
- Amount in words: whole taka in English words plus "Paisa" for fractions (for example, "Taka One Hundred One Thousand Only"); amounts are rounded half-up to 2 decimals first.

## Invoices and payments
- Invoice statuses: `draft` -> `issued` -> `cancelled`. Only drafts are editable. Issued invoices change only through cancellation (with a reason, audit-logged) followed by a new invoice.
- Payment status: `unpaid`, `partial`, `paid`, plus derived `overdue` (unpaid or partial, balance > 0, due date before today). Fully paid invoices are never overdue.
- Payments may not exceed the outstanding balance. No credit-note or refund workflow. A wrong entry is corrected by a payment reversal: a new negative row linked to the original (`payments.reverses_payment_id`, unique, so one reversal per payment); the original row is never changed.
- Invoices are created from delivered quantities; an order line cannot be invoiced beyond the delivered, not-yet-invoiced quantity.
- Revenue (reports) = issued invoice totals; Collected = sum of payments; Receivables = issued totals - payments. They are reported separately.

## Production, delivery, stock
- Production entries are the item-level allocation records: the sum of produced quantity per order item may not exceed the ordered quantity.
- Deliveries carry item-level quantities (`delivery_items`): cumulative dispatched quantity per item may not exceed produced quantity.
- Stock is a ledger (`inventory_movements`); stock on hand is the sum of movements. Completed production adds finished goods; delivery removes them. A boolean flag is not used.
- Order completion rule: the order becomes `ready` when every item's produced quantity equals its ordered quantity and all production entries are `completed`.

## Cancellation and returns
- A customer cannot cancel directly; they message the admin team. Admins may cancel an order only before any production entry starts. After that, cancellation requires the Owner Admin.
- Returns are out of scope for v1 (see FUTURE_WORK.md).
- Orders and customers use soft deletes; orders with invoices cannot be deleted.

## Tracking and privacy
- Public tracking (by tracking code or order number) shows status only: courier, status, dates, quantity. Address and contact are shown only to the owning customer or authorized staff, and the map renders only for them.
- Phone numbers are normalised to `+8801XXXXXXXXX` before encryption and before the HMAC blind index is computed.

## Accounts
- Login lockout is a time-window throttle per identifier+IP (5 attempts, 15 minutes). It never permanently locks an account.
- Newly provisioned privileged accounts must change their password at first login.
- Queue driver defaults to `sync`; emails are sent in-request, which adds latency. A mail failure is logged and shown as "could not send", never as "delivered".

## Known limitations (so far)
- Courier APIs are not integrated; courier and tracking code are stored only.
- Bangla PDF rendering needs an embedded Bangla-capable font; this is configured and documented in a later batch.
- No automated verification has been run (no PHP runtime was available in the build sandbox).

## Decisions added with the services batch

- **Production lock-in.** Production entries can be created, edited or removed only while the order is *Placed* or *In Production*. Once an order is *Ready* or later its production figures are frozen, so completed goods cannot silently change after delivery planning. Corrections after that go through an inventory adjustment by the Owner Admin.
- **Stray entries.** An order becomes *Ready* only when every item is fully produced and **every** production entry is completed. An entry that never produced anything can be removed (`ProductionService::delete`); an entry with produced quantity cannot.
- **Stock ledger references.** Movements are tagged `production_entry` or `delivery`, so a delivery counts as dispatched exactly when its `delivery_out` movement exists.
- **Quantity limits.** A single quantity (order line, size breakdown) is at most 1,000,000 pieces. A quantity of zero or less is reported with the minimum-order message.
- **Cancellation.** Only goods that actually left (a `delivery_out` movement exists) block cancelling an order. A planned or delayed delivery that never left does not.
- **Dispatching.** If a delivery had only a planned future dispatch date and is dispatched now, the dispatch date becomes today. After dispatch the dispatch date can no longer be changed or blanked.
- **Stock-only products** are checked against the free stock (on hand minus what open orders have reserved) when ordered; see "Changes after the first external review" below. Made-to-order products (the default) are not reserved.
- **Sequence numbers** come from `SequenceAllocator` (atomic counter update per type and year, rows pre-created by `SequenceSeeder`). Numbers are unique but not gapless.

## Decisions added with the supplier, QC and accounts batch

- **Purchase items are free text.** A purchase order lists materials (fabric, trims, packaging) by description, unit, quantity and unit cost. They are not linked to catalogue products and **raw-material stock is not tracked**. Receiving only records what arrived against what was ordered.
- **Purchase totals.** Total = sum of line totals (no tax, discount or freight). Lines and prices can change only while the PO is a draft. At most 50 lines; quantity 1 to 1,000,000.
- **Purchase cancellation.** A draft or a placed PO with nothing received and nothing paid can be cancelled with a reason; otherwise it cannot.
- **Receiving and paying.** Receipts and supplier payments are append-only. Over-receiving and over-paying are refused. A payment date cannot be in the future or before the PO date; non-cash methods need a reference number. This system moves no money; it records it.
- **Who may pay a supplier.** The `suppliers` permission runs purchasing; recording a supplier payment additionally needs `accounts`.
- **QC.** Sampling checks only: lot size, sample size (not above the lot), defects by class (total not above the sample). Result is the inspector's choice, except that any critical defect forbids "passed". No AQL tables, no photos, no defect catalogue. Inspections are immutable.
- **Expenses.** Categories: office, transport, production, salary, utility, other. Voided with a reason, never edited or deleted; voided entries are excluded from all totals. Salary is only counted if entered as an expense (there is no payroll).
- **Accounts summary.** Cash basis: money in = customer payments dated in the period; money out = supplier payments + non-void expenses dated in the period. Accrual view: issued (not cancelled) invoices dated in the period minus placed POs (ordered, partially received, received) dated in the period minus expenses. Receivable and payable are as of today, over all dates. It is a management view, not a ledger, tax return or audited statement.
- **Backdated entries.** Expense, payment, receipt and inspection dates may be in the past (to catch up paperwork) but never in the future.

## Decisions added with the merchandising batch

- **Scope.** A light merchandising layer: Enquiry, Style, Cost sheet, Quotation, Sample, conversion to an order, and factory assignment. It is not a PLM or T&A system: no tech-pack upload, no time-and-action calendar, no buyer-side sample approval in the portal, no LC or packing list.
- **Who can start an enquiry.** An active customer in the portal, or staff with `merchandising` on a buyer's behalf. 1 to 20 styles per enquiry; each style quantity 1 to 1,000,000; target price optional.
- **No MOQ at enquiry time.** The minimum order quantity is enforced when a quotation becomes an order, because that is when an order is actually placed.
- **Freezing.** An enquiry and its styles can be edited only while *New* or *In review*. After a quotation is sent the request is frozen, so the buyer is never quoted for something that silently changed. A style with a cost sheet, sample or quotation line cannot be deleted.
- **Margin.** A mark-up on cost, 0 to 100 percent with at most 2 decimals. Price per piece = cost per piece + margin % of cost, rounded half-up to the paisa. Costs are in BDT; there is no currency conversion, freight allocation or tax.
- **Cost sheets are internal.** No customer-facing page or query loads them. The buyer sees only the quoted price per piece.
- **Quotation validity.** Valid until a date from today up to 180 days ahead. "Expired" is derived (sent and past `valid_until`), never stored; a late acceptance is refused. Only one sent quotation per enquiry can wait for an answer at a time.
- **Answering.** The buyer accepts or declines in the portal; staff can record an answer received outside it (marked `decision_source = staff`). Accepting does **not** place an order by itself. A rejection returns the enquiry to *In review* so a revised quotation can follow. Closing or withdrawing an enquiry rejects any quotation still waiting.
- **Conversion.** Staff with both `merchandising` and `orders` convert an accepted quotation. Each quoted style becomes a hidden made-to-order product (`is_listed = false`, category *Custom styles*, inactive), then the order is placed through `OrderService::place` in one transaction. If the MOQ or any other rule fails nothing is created. One quotation gives at most one order.
- **Delivery details.** Address and contact number are entered at conversion time (staff ask the buyer); they are not part of the enquiry.
- **Samples.** Proto, fit, pre-production and shipment samples, tracked by staff only. Steps: requested to in development or sent; in development to sent; sent to approved or rejected. Approved and rejected are final; a revised sample is a new record. Sample comments are internal.
- **Factories.** A supplier has a type, *material* or *factory*. Only an active factory can be assigned to a cost sheet, a sample or an order, and not to a delivered or cancelled order. If all styles in a converted quotation name the same factory the order gets it automatically; otherwise staff choose on the order page.
- **Notifications.** Sending a quotation notifies the buyer in the portal and by email (best effort; the send is never undone by a mail problem).


## Changes after the first external review (v1.0.0)

- **Stock-only products:** an order that lists the same product on several lines is checked against stock as a total, and the product rows are locked (`lockForUpdate`, effective on MySQL, a no-op on SQLite) while the order is placed. Stock **is now reserved**: for a stock-only product, an open order (placed, in production, ready, dispatched) claims its ordered quantity until the pieces are booked out at dispatch; cancelling releases it. A new order may use only `stock on hand - reserved`. Made-to-order products are never reserved. Completing the "production" entry of a stock-only item (picking and packing) books **no** new stock; dispatch takes the pieces out of the ledger once.
- **MOQ on quotation conversion:** a style accepted below the minimum order quantity can be converted only when staff enter a written reason. The reason and the override flag are stored in the audit log entry `quotation.converted`. The customer order form still enforces the MOQ with no override.
- **Order edit dates:** changing the requested date of an existing order to a past day is refused, as when placing an order. An old order may keep its stored date.
- **Pricing wording:** the cost sheet field is a **markup** on cost (price = cost + markup % of cost), not a margin on price; a 25% markup is a 20% margin. The database column is still named `margin_percent`.
- **Two-factor sign-in:** staff, Admin and Owner Admin only (customers are not covered). TOTP with SHA-1, 30 s, 6 digits, one step of clock drift each way. No QR image (no library was added): the setup key is typed into the app. `REQUIRE_2FA` defaults to `false` in code (so tests and existing installs keep working) and to `true` in `.env.example`; `buyingcore:doctor` warns when it is off in production. A required account must finish setup before reaching any admin page; the JSON endpoints answer 403. 2FA cannot be turned off while required.

## Time & Action calendar and backups (production-readiness round)

- The T&A **template** (9 milestones, 45 to 0 days before the delivery date) is a generic garment-buying pattern, not your factory's real lead times. Change `buyingcore.ta.template` in `config/buyingcore.php`; existing calendars are not rewritten.
- A calendar is created once per order from a delivery date that is today or later; afterwards staff edit, add (up to 30) or remove milestones. Dates in the past are allowed when a milestone is edited (a late order starts overdue).
- Only live orders can be changed: a delivered or cancelled order's calendar is read-only and is not alerted.
- A milestone is completed on today or an earlier date, never a future one. Completion order is not enforced. Reopening is allowed and clears the alert marker.
- "Due soon" is `TA_DUE_SOON_DAYS` (2). A milestone is mentioned once when it first qualifies; an overdue one is repeated every `TA_REPEAT_DAYS` (3) days. Moving its date or owner makes it alertable again.
- Recipient: the milestone's responsible person if still an active team member; else the order's creator if still an active team member; else every active Owner Admin. Customers are never emailed from T&A. The email names the order number and milestone only.
- A milestone is marked "alerted" only after the mail transport accepted the email; a failure is logged, the command exits non-zero and it is retried the next day.
- Permission: the existing `orders` permission covers the calendar (no new permission was added).
- Backups cover the **database only**. Uploaded files and `.env` (which holds `APP_KEY`) must be copied separately, and encrypted columns are unreadable without the same `APP_KEY`. Backups are checked by restoring them into `<db>_restore_check`; a database user without CREATE/DROP on that schema gets a clear failure, not a silent pass.


## Export document and AQL formats (reference samples received 2026-10-19; L/C, invoice and packing list built, AQL NOT yet built)

The owner supplied text samples of an EXP form, Bill of Lading, Commercial Invoice, Packing List and an AQL 2.5/4.0 inspection report. They are illustrative samples, not forms issued to this business, so they are recorded here as the working reference and must be checked against what the real bank, C&F agent and buyer require before go-live.

What the samples fix as requirements for a later phase:
- Commercial Invoice, Packing List, EXP and B/L data are all in **USD** (FOB unit price in dollars, total in words), tied together by the invoice number, EXP number, Master L/C number and PO number. BuyingCore today is BDT only, so these documents need a per-document currency and an exchange-rate snapshot; the BDT ledger is unchanged.
- Packing list rows are per carton range and colour with a size breakdown (S/M/L/XL), pcs per carton, net and gross weight, carton size and CBM.
- AQL report: lot size gives a sample size and accept/reject numbers for Major 2.5 and Minor 4.0 (the sample's 200 pieces, 10 major and 14 minor matches ANSI/ASQ Z1.4 general level II for a lot of 10,000); defect rows by class; result Passed / Rejected / Pending re-work. Critical defects are zero-tolerance.

Problems found in the samples (so the system must calculate and validate, never copy):
- Packing list: 500 cartons of 30 pcs is 15,000 pcs, but the totals say 10,000 pcs (that is 20 pcs per carton).
- Packing list: a 60 x 40 x 30 cm carton is 0.072 CBM, so 500 cartons are 36 CBM, not 18.5 CBM.

Limits of what the software can honestly do:
- The **B/L is issued by the shipping line** and the **EXP form is a Bangladesh Bank form completed with the authorised-dealer bank, which assigns its number**. BuyingCore can store their numbers and data and print a data sheet or draft for the forwarder or bank, but it cannot produce a legally valid original.


## Export and commercial module (built; see also the reference-sample findings above)

- **Not official documents.** The B/L is issued by the shipping line and the EXP form by the authorised dealer bank. The software stores their numbers and prints data sheets for them. The Commercial Invoice and Packing List are the business's own documents.
- **Currency.** The ledger (invoices, payments, accounts) stays BDT. L/Cs and shipments use the L/C's currency (BDT, USD or EUR; more can be added in `buyingcore.currencies`). The exchange rate (BDT per 1 unit, up to 4 decimals, below 1000) is optional, typed by staff, saved with the invoice, and used only for a BDT equivalent (half-up). The system never fetches rates. Maximum invoice total 99,999,999.99; unit price up to 99,999.99; quantity up to 10,000,000 per line.
- **Everything on the documents is calculated:** line amount = quantity x unit price in minor units (no floating point), subtotal, freight, insurance, total, cartons, pieces, net and gross weight (kg, 3 decimals from whole grams), CBM (carton cm x cm x cm summed, rounded once to 3 decimals). The words use the L/C currency ("Say ... Only").
- **Incoterm rules:** FOB and FCA carry no freight or insurance; CFR carries freight only (must be above zero); CIF carries both (both above zero). "Freight prepaid" with FOB/FCA, or "collect" with CFR/CIF, is allowed but shown as a warning.
- **Packing rows** are runs of identical cartons. Sizes (optional, `S:5, M:10`) must add up to pieces per carton. Carton ranges may not overlap; to issue they must run 1..N without gaps; the pieces packed for each style and colour must equal the invoiced quantity exactly; gross weight may not be below net.
- **L/C use.** Only issued and shipped invoices use the L/C. The limit is amount plus tolerance, rounded down to the cent. A draft over what is left is refused when saved, and issuing is checked again under a lock. Cancelling a shipment releases its value; its invoice number is never reused.
- **Dates.** Issuing needs an open L/C, today on or before the latest shipment date and the expiry date, and an invoice date between the L/C issue date and today (empty = today). Shipped-on-board date may not be in the future, before the invoice date, or after the latest shipment date (the bank would call it a discrepancy; amend the L/C first). Past latest-shipment dates are never overridden by the software.
- **Locking.** A draft is fully editable; an issued invoice is locked and only gains booking, vessel, B/L and EXP details. Marking shipped needs the B/L number and date. EXP details can still be added after shipping. An L/C with active shipments cannot be cancelled, shrunk below its use, or change currency.
- **Back-to-Back L/Cs:** same currency as the Master; total of non-cancelled ones may not exceed the Master amount (and an optional percent cap, not assumed because the real limit depends on your bank); dates must be in order.
- Not covered: partial-shipment or transhipment clauses, document-presentation deadlines after shipment, discount/margin on B2B, UCP 600 compliance checks, a company ERC number setting (the ERC number is typed on each shipment; there is no settings field for it yet).


## Tech pack and BOM costing

- **Files** are staff-only (merchandising permission); no buyer page lists or serves them. Allowed types: PDF, PNG, JPG/JPEG, XLSX, DOCX, up to 10 MB each, 15 per style. The content is checked (PDF/PNG/JPEG signature; Office files must be a ZIP holding `[Content_Types].xml` and `xl/workbook.xml` or `word/document.xml`), and the extension must agree with it. HTML, SVG, PHP, archives and files without an extension are refused. **There is no antivirus scan**: a valid-looking file can still contain something harmful for the person who opens it, so open downloads with normal care.
- Files are stored on the private disk under random names; the uploaded name is cleaned and used only as a label. Downloads are always attachments, with `nosniff` and a locked-down CSP. Backups cover the database only: the files folder (`storage/app/private/style-files`) must be copied separately (see the backup guide).
- Uploading and deleting follow the cost-sheet rule: allowed until the enquiry is converted to an order or closed. Downloading stays allowed. Deleting is permanent (no recycle bin).
- **BOM maths:** line cost per piece = consumption x (1 + wastage%) x unit price, all in BDT, in integer arithmetic, rounded half-up to the paisa once per line; the total is the sum of the rounded lines. Limits: consumption 0.0001 to 99.9999 per piece, wastage 0 to 100% (2 decimals), unit price 0.0001 to 9,999.9999, up to 40 lines. A line must cost at least 0.01 BDT per piece (the cost sheet works in whole paisa): group tiny items (thread, labels) into one "set" line. The same material in the same category may appear once.
- Units are a fixed list (metre, yard, kg, gram, piece, set, cone, roll). The BOM does not convert between units: a price per kg goes with consumption in kg.
- The BOM is not the cost sheet. "Fill material lines from BOM" replaces the fabric, trims, accessories and packaging rows ON THE SCREEN with the BOM lines and keeps the other rows (cutting, freight, ...) of the saved sheet; nothing is saved until the person saves it. A BOM edited later does not change a saved cost sheet.
- Not covered: size-wise consumption, colour-wise consumption, fabric shrinkage by lot, supplier quotes per material, currency conversion (BDT only), buyer-visible tech packs, version history of files.


## AQL inspection and factory compliance

- **The sampling table is a transcription, not a copy of the standard.** Plans are single sampling, normal severity, general inspection level II, lots of 151 pieces and above, AQL 2.5 and 4.0 only. Code letters by lot size: 151-280 G, 281-500 H, 501-1,200 J, 1,201-3,200 K, 3,201-10,000 L, 10,001-35,000 M, 35,001-150,000 N, 150,001-500,000 P, 500,001+ Q. (Sample, accept) at AQL 2.5: G 32/2, H 50/3, J 80/5, K 125/7, L 200/10, M 315/14, N-Q 500/21. At AQL 4.0: G 32/3, H 50/5, J 80/7, K 125/10, L 200/14, M-Q 315/21. Reject = accept + 1. The tests check internal consistency (sample and accept never shrink as the lot grows; probability of accepting a lot exactly at the AQL is 94-99.5% for every plan) and the 10,000-piece anchor from a sample report (200 pcs, Major 2.5 accept 10, Minor 4.0 accept 14). **These checks cannot prove each cell equals the published table: compare the table with ANSI/ASQ Z1.4 or your buyer's manual before relying on it.**
- Above 35,000 pieces the standard's arrows lead to 500 pcs (AQL 2.5) and 315 pcs (AQL 4.0); when Major and Minor give different sample sizes the larger is inspected and each class is judged on its own accept number.
- Critical defects: accept 0. Each defective piece is counted once, under its most serious defect; the system sums the lines per class and does not check this for you. AQL results have no "hold": the verdict is passed or failed.
- Tightened/reduced inspection, levels I and III, double sampling, per-size or per-colour sampling and inspection of lots under 151 pieces are not built in.
- Certificates are records typed by staff; no file is attached and nothing is verified with the issuing body. The capacity warning is rough: order quantity divided by stated pieces per day, against calendar days to the requested date (no holidays, no other orders at the factory). Warnings never block an assignment.


## Role presets

- The five presets are suggestions: Senior Merchant (merchandising, orders, production, deliveries, customers, products, messages, reports, suppliers), Junior Merchant (merchandising, orders, products, messages), Commercial Manager (commercial, invoices, payments, orders, deliveries, reports), QC Inspector (qc), Accountant (accounts, invoices, payments, reports). Adjust them to your company's real duties.
- A preset is applied in the browser and saved as ordinary permissions. There is no stored "role" for these jobs, so the staff list shows module counts, not job names. "Senior" and "Junior" differ only in the modules above; the system has no approval limits or amount limits per person.

## Supplier portal and material stock

- **A supplier login sees purchase-order lines, quantities, unit prices and totals of its own placed orders** (ordered, partly received, received, cancelled). It never sees drafts, payments, internal notes, the customer order a PO belongs to, other suppliers or any other module. Another supplier's order is a 404.
- Its only action is giving a delivery date (today to 365 days ahead) on a placed order that is not fully received; it may change it until then. It does not confirm prices, accept quantities or upload documents. The date is information for staff; it does not change the PO's expected date.
- Logins are created by staff with the Suppliers permission (not only the Owner Admin). The temporary password is typed by staff and given to the supplier outside the system; the supplier must change it at first sign-in (12 characters, mixed case, a number). Two-factor sign-in is not offered to supplier logins. Password reset by email works like for other accounts. A supplier cannot be deleted while it has logins (database restriction); deactivate it instead.
- **Material stock is separate from purchase orders.** Receiving a PO does not add stock; staff record a stock receipt (optionally naming the PO). Stock is not linked to a style's BOM or reserved for orders: an issue may name an order, nothing more. Materials are not priced; there is no stock valuation.
- Quantities are whole thousandths (up to 999,999.999). Movements are never edited or deleted; a mistake is corrected with an adjustment that needs a reason. The unit and category of a material cannot change once it has movements.
- Material stock uses the Suppliers permission; there is no separate stock-keeper permission.

## SMS, online payment, off-site copy
- SMS is opt-in per customer, capped at 6 per customer per day, sent through a generic https form-POST gateway (field names configurable). The provider was not chosen by the owner; this default is an assumption.
- Online payment uses SSLCommerz (assumed; the owner did not name a gateway). It always pays the **full outstanding balance** of an issued invoice, between BDT 10.00 and 500,000.00. No part payments, refunds or gateway fees are modelled.
- A gateway payment that cannot be matched or applied is held as "Needs review"; a person resolves it outside the system.
- Off-site backup copy targets any S3-compatible service through Flysystem. WhatsApp is not built.

# BuyingCore: Admin Manual (Owner Admin, admins and staff)

> **Screenshots are placeholders.** The application has been run in a sandbox but no screenshots were taken; capture each `![SCREENSHOT TO ADD: …]` after the first real installation into `docs/screenshots/`. Rules below come from the services and forms in the code; error messages are quoted where the code defines them.

## 1. Roles and permissions

| Role | Can do |
|---|---|
| **Owner Admin** | Everything, including **Settings** and **Staff** |
| **Admin** | Every module except Settings and Staff |
| **Staff** | Only the modules the Owner grants |
| **Customer** | Portal only (`/account`); no access to `/admin` |

| Permission | Menu / pages it opens |
|---|---|
| `orders` | Orders, order edit, factory assignment, follow-ups |
| `production` | Production list and per-order production log |
| `deliveries` | Deliveries, challans |
| `invoices` | Invoices, issue/cancel/email; follow-ups |
| `payments` | Record a customer payment on an invoice |
| `customers` | Customers (view, activate/deactivate) |
| `products` | Products, categories, stock adjustment |
| `messages` | Customer conversations |
| `reports` | Reports and exports |
| `audit_logs` | Audit log |
| `merchandising` | Enquiries, styles, cost sheets, samples, quotations |
| `suppliers` | Suppliers and purchase orders (paying a supplier also needs `accounts`) |
| `qc` | Quality inspections |
| `accounts` | Expenses and the accounts summary |
| `settings` | Settings (owner only) |
| `staff` | Staff management (owner only) |

Converting a quotation into an order needs **both** `merchandising` and `orders`. A page you may not open answers **403**. The sidebar shows only your modules.

## 2. First login

1. Open `/admin`. Sign in with the Owner Admin email/username and the initial password.
2. You are **forced to change the password** (12+ characters, upper and lower case, a number).
   ![SCREENSHOT TO ADD: admin-force-password-change](screenshots/admin-force-password-change.png)
3. If your organisation requires two-factor sign-in (`REQUIRE_2FA=true`, the recommended production setting), you are sent to **Security** next. Install an authenticator app (Google Authenticator, Microsoft Authenticator, Aegis, 2FAS), choose *Add account* then *Enter a setup key*, type the key shown, then type the 6-digit code to confirm. **Save the 8 recovery codes** shown once: each works one time if you lose your phone.
4. Open **Settings**: company name, address, phone, email, **invoice footer**, **default minimum order quantity** (default 100), **invoice due days**. Save.

## 3. Dashboard

Cards for orders (total, placed, in production, ready), delayed deliveries, invoices (unpaid, overdue), unread messages and follow-up tasks, plus a recent-orders table. Each card links to the filtered list.
![SCREENSHOT TO ADD: admin-dashboard](screenshots/admin-dashboard.png)

## 4. Orders (`orders`)

- **List** with filters and a **CSV export**. **Bulk status** changes several orders at once (each is checked individually).
- **Order page:** details, status, lines, deliveries, invoices, production log, follow-up tasks, **factory** card, slip (HTML/PDF).
  ![SCREENSHOT TO ADD: admin-order-detail](screenshots/admin-order-detail.png)
- **Status flow** (forward only): Placed → In Production → Ready → Dispatched → Delivered. *Ready* and *Dispatched/Delivered* normally follow real production and delivery progress; the screen warns that forward steps must match reality.
- **Edit details** changes name, contact, address, requested date and notes. Order **lines cannot be edited**; cancel and re-place instead. A Delivered or Cancelled order cannot be edited.
- **Cancel** needs a reason (3+ characters) and is refused when: a non-cancelled invoice exists (*"Cancel the order's invoices first."*), a delivery has left (*"An order with dispatched deliveries cannot be cancelled."*), or production has started and you are not the Owner Admin (*"Production has started. Only the Owner Admin can cancel this order."*). Delivered orders cannot be cancelled.
- **Factory:** choose an active supplier of type *factory* and press **Save factory**, or choose *No factory*. A Delivered or Cancelled order's factory cannot change.

## 5. Production (`production`)

**Production → order** shows each line's ordered, produced and remaining quantity. Add an entry: **line**, **description**, **produced quantity**, **status** (Queued, In Production, Quality Check, Completed, Delayed), start/finish times, assignee, remarks.
- The total produced for a line can never exceed the ordered quantity.
- A **Completed** entry must have produced something and books finished goods into stock.
- Entries can be edited or removed only while the order is **Placed or In Production**; once the order is Ready or later they are locked. An entry with produced quantity cannot be removed. Progress % is calculated, not typed.
- The order becomes **Ready** only when every line is fully produced and **every** entry is Completed.
  ![SCREENSHOT TO ADD: admin-production-log](screenshots/admin-production-log.png)

## 6. Deliveries and challans (`deliveries`)

**New delivery** (from the order): choose lines and quantities (only goods produced in Completed entries and not yet in another delivery), **courier** (Pathao, Steadfast, RedX, Own Delivery), optional tracking code (3–60 letters/digits/`. _ / -`), dispatch and expected dates, delivery address and contact (Bangladeshi mobile), optional latitude/longitude (both or neither), remarks.
- Status flow: Pending Dispatch → In Transit → Out for Delivery → Delivered; **Delayed** can be set and cleared back to In Transit/Out for Delivery/Delivered.
- Stock leaves the ledger once, when a delivery first leaves *Pending Dispatch*. Partial deliveries are allowed.
- **Challan** has an HTML view and a PDF. Courier APIs are **not** integrated: courier and code are labels only.
  ![SCREENSHOT TO ADD: admin-delivery-form](screenshots/admin-delivery-form.png)

## 7. Invoices (`invoices`) and payments (`payments`)

1. **New invoice** from an order: tick the **delivered, not-yet-invoiced** delivery lines (priced at the order price). Optional **discount** (none, fixed BDT not above the subtotal, or percent 0–100), billing address, due date (default from Settings), notes, checked-by and authorized-by.
2. A number is assigned when the **draft** is created; lines and discount can change only in draft.
3. **Issue** the invoice: the customer is notified (a mail outcome note is shown; it never claims delivery). **Email invoice** sends the PDF. **Print** and **PDF** are available.
4. **Record payment** (needs `payments`): amount (up to 2 decimals, not above the balance), method (cash, bank, bKash, Nagad, cheque), **reference number** (required for every method except cash), payment date (not in the future), notes. Payments are **append-only**: there is no edit or delete. A wrongly recorded payment is cancelled with **Reverse** on its row (needs `payments`, a written reason is required): the system adds a new negative entry that points at the original, the balance and payment status are recalculated, and the original stays on record. A payment can be reversed once, and a reversal cannot be reversed (record the payment again instead). An invoice whose net paid amount is zero can be cancelled. This is not a refund of money to the buyer; handle that outside the system.
5. **Cancel** an issued invoice only **before any payment**, with a reason.
6. *Overdue* is derived: issued, balance above zero, due date before today.
   ![SCREENSHOT TO ADD: admin-invoice-detail](screenshots/admin-invoice-detail.png)

**Follow-ups** (`orders` or `invoices`): create and tick off follow-up tasks per order/invoice (for example payment chasing).

## 8. Customers (`customers`)

List and search (a phone number matches only when typed **exactly**), open a customer to see their orders and details, and **Activate/Deactivate**. A deactivated customer is logged out on their next request.

## 9. Products, categories, stock (`products`)

- **Products:** SKU, name, category, description, unit price, sizes, badges, **made-to-order** flag, active flag, **image** (JPG/PNG/WebP, max 2 MB, max 6000×6000; SVG refused). A product that appears on orders is **deactivated instead of deleted**.
- **Categories:** name, description, order, active.
- **Stock adjustment:** a signed whole number (not 0, within ±1,000,000) and a **note** (3+ characters); stock can never go below zero. Adjustments are ledger entries.
- Products created from accepted quotations are hidden (not listed in the catalogue) in the category *Custom styles*.
  ![SCREENSHOT TO ADD: admin-product-form](screenshots/admin-product-form.png)

## 10. Merchandising (`merchandising`)

Flow: **Enquiry → Styles → Cost sheet → Quotation → (Samples) → Convert to order**.
1. **Enquiries → New enquiry** (staff entry for a buyer by phone/email) or open one the buyer sent. Status *New*; **Mark in review** is optional.
2. **Styles:** edit or add styles (up to 20) while the enquiry is *New* or *In review*. A style with a cost sheet or sample cannot be removed.
3. **Cost sheet** (per style, internal): lines by category (fabric, trims, accessories, packaging, cutting & making, testing, freight, other), each with a cost per piece. Enter the **margin %** (0–100, up to 2 decimals). **Price per piece = cost + margin % of cost**, rounded to the paisa (example: cost 159.75 + 12.5% = 179.72). Optionally choose the **planned factory**. Saving replaces the lines.
   ![SCREENSHOT TO ADD: admin-costing-form](screenshots/admin-costing-form.png)
4. **Quotation:** **New quotation** → tick the styles to include, leave quantity/price blank to use the style quantity and the cost-sheet price, or type your own; set **valid until** (today up to 180 days) and notes → **Save draft**. Drafts are editable; **Send to buyer** freezes the lines, marks the enquiry *Quoted* and notifies the buyer. Only **one** quotation per enquiry can be waiting for an answer.
   ![SCREENSHOT TO ADD: admin-quotation-form](screenshots/admin-quotation-form.png)
5. **Answer:** the buyer answers in the portal, or you press **Record answer** (accepted/rejected + a note) for an answer given by phone or email. *Rejected* returns the enquiry to *In review*; *Accepted* marks it *Accepted*. An unanswered quotation past its date shows **Expired** and cannot be accepted.
6. **Convert to an order** (needs `merchandising` **and** `orders`): enter the **contact number**, **delivery address**, optional name on the order, requested date and notes → **Create order**. Each quoted style becomes a hidden made-to-order product and the order is placed in one step. The **minimum order quantity applies**: if any line is below it, the conversion fails and nothing is created. If every style's cost sheet names the same factory, the order gets it automatically; otherwise set it on the order page. One quotation gives at most one order.
7. **Samples** (on each style): **Request sample** (proto, fit, pre-production, shipment; optional factory, due date, comment). Steps: Requested → In Development or Sent; In Development → Sent; Sent → Approved or Rejected. The date field is the sent date (for *Sent*) or the decision date (for *Approved/Rejected*; it cannot be in the future or before the sent date). Approved and Rejected are final; request a new sample for a revision. Samples are internal; buyers do not see them.
8. **Close enquiry** (with a reason) any time before it is converted; a quotation still waiting is rejected.

## 11. Suppliers and purchase orders (`suppliers`)

- **Suppliers:** name, **type** (*material* supplier or *factory*), contact person, email, phone, address, payment terms, notes; deactivate instead of delete. Only *factories* can be chosen as a factory.
- **Purchase order:** supplier (active), optional linked customer order (order number only), order date, expected date, notes, and up to 50 free-text lines (description, unit, quantity, unit cost). Statuses: **Draft** (editable) → **Ordered** (**Place order**: lines frozen) → **Partially received** → **Received**; or **Cancelled**.
- **Record goods received:** enter quantities per line (never above the outstanding quantity) and the date. Receipts are append-only. Raw-material stock is **not** tracked.
- **Record supplier payment** (needs `suppliers` **and** `accounts`): amount (not above the balance), method, reference (except cash), date (not future, not before the PO date). Append-only.
- **Cancel** only a PO with nothing received and nothing paid, with a reason.

## 12. Quality control (`qc`)

**New inspection:** order (and optionally a line), inspection type, **lot size**, **sample size** (not above the lot), defects by class (**critical / major / minor**, total not above the sample), **result** (passed / failed / …) and remarks. Any critical defect forbids *Passed*. Inspections cannot be edited or deleted; record a new one for a re-check. Defect rate is calculated.

## 13. Expenses and accounts (`accounts`)

- **Expenses:** date, category (office, transport, production, salary, utility, other), amount, description, optional supplier/order. A wrong entry is **voided with a reason**, never edited or deleted; voided entries are excluded from totals. Salary appears only if you enter it as an expense.
- **Accounts summary** for a period: **cash basis** (customer payments in; supplier payments + expenses out) and **accrual view** (issued invoices minus placed purchase orders minus expenses), plus today's **receivable** and **payable**. It is a management view, not a ledger, tax return or audited statement.

## 14. Reports (`reports`)

Types: Orders, Production, Deliveries, Invoices, Payments, Customers, Monthly sales summary. Filter by date range (up to 366 days), status and customer, then view in the browser (first 2,000 rows), **PDF**, or **CSV** (no row cap; cells starting with `= + - @` are neutralised).

## 15. Messages (`messages`)

Customer conversations: open a thread, read, reply (up to 10 messages per minute). The sidebar badge shows unread customer messages.

## 16. Audit log (`audit_logs`)

Read-only list of who did what and when (order, invoice, payment, quotation, staff, settings actions…). Sensitive values are redacted and entries cannot be changed.

## 17. Settings and staff (owner only)

- **Settings:** see §2. Changing the default MOQ affects new orders and conversions immediately.
- **Staff:** create a staff member (12+ character password, forced change at first login), tick **only** the permissions they need, **reset password**, **reset two-factor sign-in** (for a lost phone and lost recovery codes; the person sets it up again at their next sign-in), **activate/deactivate**. You cannot edit the Owner Admin account.
  ![SCREENSHOT TO ADD: admin-staff-permissions](screenshots/admin-staff-permissions.png)

## 18. Daily and weekly routine

| When | Check |
|---|---|
| Daily | Dashboard cards; new enquiries and orders; unread messages; delayed deliveries; overdue invoices; follow-up tasks |
| Daily | Quotations waiting for an answer or about to expire; samples due |
| Weekly | Purchase orders awaiting goods or payment; accounts summary for the week; QC results; inactive customers/products |
| Monthly | Monthly sales report; export CSVs for the accountant; review staff permissions; verify the latest backup restores (`BACKUP_RECOVERY.md`) |

## 19. Troubleshooting for staff

| You see | Why | What to do |
|---|---|---|
| 403 on a page | Missing permission | Ask the Owner to grant it |
| "Production has started. Only the Owner Admin can cancel this order." | Cancellation after production started | Ask the Owner Admin |
| "Cancel the order's invoices first." | A live invoice exists | Cancel the invoice (only possible before payments) |
| "An order with dispatched deliveries cannot be cancelled." | Goods already left | Handle as a return outside this version |
| Cannot record a payment | Missing `payments` permission, amount above the balance, future date, or no reference for a non-cash method | Fix the field shown |
| Cannot create an invoice | No delivered, not-yet-invoiced goods | Mark the delivery Delivered first |
| Cannot pay a supplier | Needs `suppliers` **and** `accounts`; or amount above the balance | Ask the Owner |
| Cannot convert a quotation | Not accepted, already converted, line below MOQ, or you lack `orders` | Record the buyer's answer first; check quantities |
| Cannot edit an enquiry/style | A quotation was sent (request frozen) or the enquiry is closed/converted | Close it and start a new enquiry, or reject/let the quotation be answered |
| Cannot send a quotation | Another quotation for the enquiry is waiting, no lines, or the date passed | Record the other answer, add lines, fix the date |
| Factory cannot be chosen | Supplier is not an active *factory* | Edit the supplier type in Suppliers |
| Stock adjustment refused | Would go below zero | Enter a smaller negative number |

## 20. Two-factor sign-in (Security page)

Every staff, Admin and Owner Admin account has a **Security** link in the top bar.

- **Sign-in with 2FA:** after the password, enter the 6-digit code from the app, or one recovery code (works once). A code cannot be used twice. Five wrong codes lock the account for 15 minutes.
- **New recovery codes:** Security page, enter your password. The old codes stop working. Save the new ones; they are shown once.
- **Turn off:** needs your password and a current code, and is not possible when the deployment requires 2FA.
- **Lost phone, have recovery codes:** sign in with a recovery code, then set up the app again (turn off, set up).
- **Lost phone, no recovery codes:** ask the Owner Admin to use *Reset two-factor sign-in* on your staff page. If the Owner Admin is the one locked out, the only fix is a database change by whoever runs the server (set the user's `two_factor_*` columns to NULL), so keep the recovery codes safe.
- Keep the phone clock on automatic time; codes depend on it.

## 21. Time & Action calendar (`orders` permission)

1. Open an order and find the **Time & Action** panel. If it is empty, choose the delivery (ex-factory) date and press **Create T&A calendar**: the standard milestones are dated backwards from it. Change any date that does not fit this order (open **Edit or remove**).
2. When a step is finished, set the date it was really done (default today) and press **Mark done**. The panel then shows whether it was early, on time or late. **Reopen** undoes a mistake.
3. **Add a milestone** for anything special (buyer inspection, wash approval). Give it a responsible person so the reminder reaches the right inbox.
4. **T&A calendar** in the menu lists every open milestone of live orders: overdue first, then due soon, then upcoming. Use "Only milestones assigned to me" for your own list. The bottom of the page lists live orders that have no calendar yet.
5. Every morning at 08:00 the system emails each person a digest of their overdue and due-soon milestones. It needs the cron line from the deployment guide.

## 22. Backups (Owner Admin / server person)

- A backup runs every night at 03:15 and a restore test every Sunday at 04:15. If either fails, `BACKUP_ALERT_EMAIL` is told (set it in `.env`).
- `php artisan buyingcore:doctor` shows the age of the newest backup.
- Copy the backup folder off the server. Full steps, including restoring by hand: `docs/BACKUP_RESTORE.md`.


## 23. Export and commercial (`commercial` permission)

1. **L/Cs > Record L/C**: enter the L/C or contract number, buyer, banks, currency, amount, tolerance (only if the L/C states one), the three dates and payment terms. The L/C page shows how much is invoiced and how much is still available.
2. **Back-to-Back L/Cs** are added on the L/C page. The total cannot pass the Master L/C amount.
3. **New shipment / invoice** (from the L/C page): fill the parties and terms, then the invoice lines and the packing list. You never type totals, cartons, weights or CBM; they are calculated. Save as a draft. A draft does not use up the L/C.
4. On the shipment page, **Ready to issue?** lists everything still wrong (L/C expired, packing list does not match the invoice, a gap in the carton numbers, over the L/C amount). Fix them, then **Issue invoice**: the invoice number is assigned, the invoice is locked and the L/C value is used.
5. Documents: Commercial Invoice, Packing List, EXP form data sheet and B/L particulars, each as a page (print) and a PDF. Drafts are stamped DRAFT.
6. After booking, enter the booking, vessel, B/L number and shipped-on-board date, then **Save and mark shipped**. Add the EXP number from your bank when you get it.
7. **Cancel shipment** needs a reason and releases the L/C value. The invoice number is not reused.
8. The EXP form and the B/L are issued by the bank and the shipping line. These sheets only help you fill their forms; they are not the originals.

## 24. Tech pack and BOM (`merchandising` permission)

1. On an enquiry, open a style and press **Tech pack & BOM**.
2. **Files:** choose the kind, pick the file and press Upload (PDF, PNG, JPG, XLSX or DOCX, up to 10 MB, 15 per style). The buyer cannot see these files. Download opens it as an attachment; Delete is permanent.
3. **BOM:** one row per material: category, material, unit, how much goes into ONE finished piece, wastage %, and the unit price in BDT. The cost per piece is calculated for you; the totals by category are shown at the bottom. Leave unused rows empty. Put tiny items into one "set" line (every line must cost at least 0.01 BDT per piece).
4. On the **cost sheet**, press **Fill material lines from BOM**: the form is pre-filled and nothing is saved until you press Save cost sheet. Add cutting, freight and other costs, then save.
5. Once the enquiry is converted to an order or closed, files and the BOM can be read and downloaded but not changed.


## 28. Online payments and SMS (`payments` permission for the list)
*Admin > Online payments* lists every attempt a customer made through "Pay online". "Needs review" means money may have been taken but the system did not put it on the invoice (amount or currency differed, the gateway flagged risk, or the invoice was already paid or cancelled). Check the transaction in the SSLCommerz panel and record the outcome by hand. SMS is sent only to customers who ticked "SMS updates" on their profile. Setup: `docs/INTEGRATIONS.md`.

## 27. Job presets (Owner Admin)

On **Add staff** and on a staff member's **Module permissions**, press a preset (Senior Merchant, Junior Merchant, Commercial Manager, QC Inspector, Accountant) to tick the usual modules for that job, then adjust and save. **Clear all** unticks everything. A preset changes only the ticks on the screen; nothing is saved until you press the save button.

## 26. Supplier portal and material stock (`suppliers` permission)

**Portal logins.** Open a supplier > **Supplier portal logins** > enter name, email, username and a temporary password of at least 12 characters > Create login. Tell the supplier the address (`/login`), their username and the temporary password yourself; the system sends nothing. They must choose a new password at first sign-in, then see **My purchase orders**. You can deactivate a login at any time; deactivating the supplier itself also stops all its logins. Up to 5 logins per supplier. On a purchase order, **Supplier's date** shows the delivery date the supplier gave (a yellow tag appears when it is after your expected date).

**Material stock.** Sourcing and finance > **Material stock** > Add material (code, name, category, unit, optional reorder level). On the material page: **Receive** (quantity, date, optional PO), **Issue to production** (quantity, date, optional order) and **Adjust** (add or remove with a reason, for stock counts). Stock cannot go below zero; history cannot be edited. The list can be filtered to low stock (at or below the reorder level). Receiving a purchase order does not add stock automatically: record the receipt here too.

## 25. AQL inspection and factory compliance

**AQL inspection (`qc` permission).** Quality control > **New AQL inspection** > choose the order > enter the date, lot size and the Major and Minor AQL (usually 2.5 and 4.0). Add each defect as a line (class, description, number of pieces); leave spare rows empty. On Save the system works out the sample size and the accept/reject numbers from the lot size and decides the result: PASSED only if there is no critical defect, major defects are at or below the Major accept number and minor defects are at or below the Minor accept number; otherwise FAILED. You cannot change the plan or the verdict. The inspection page has **Print report** and **Download PDF**. Records cannot be edited; record a new inspection and explain in the remarks.
- The defects counted cannot be more than the sample size. Lots under 151 pieces, other AQL values and other inspection levels are not built in: use the **manual inspection** form with the plan your buyer gave you.
- **Check the table once** against your buyer's inspection manual or your copy of the standard (list in docs/ASSUMPTIONS.md).

**Factory capacity and certificates (`suppliers` permission).** Open a supplier of type Factory. Under **Capacity** enter lines, workers and pieces per day. Under **Compliance certificates** add each certificate (type, number, expiry; optional issue date). A certificate counts as valid through its expiry date, shows as expiring in the last 30 days and as expired after. When you assign a factory to an order the assignment always saves; a yellow notice appears if the factory has no valid certificate or if pieces per day cannot cover the order quantity before its requested date (a rough check on calendar days).

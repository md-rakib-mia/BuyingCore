# BuyingCore: Future work and known gaps

Everything here is **not built**. It is grouped by how it was asked for and by what the code honestly lacks.

## 1. Planned extensions (from the project brief)

| Item | Idea | Notes |
|---|---|---|
| Mobile application | A native or PWA client for buyers and factory staff | Would need a JSON API; the app is server-rendered Blade with only a few JSON endpoints (assistant, message polling). |
| Payment gateway | bKash/Nagad directly; part payments; refunds; fee accounting | SSLCommerz full-balance checkout is built (`docs/INTEGRATIONS.md`) but not tested against the real service. |
| Courier API | Pathao, Steadfast, RedX booking and live status | Courier names are labels only. |
| n8n / workflow automation | Webhooks on order, invoice, quotation events | Observers exist (`OrderObserver`, `InvoiceObserver`) as a natural hook point. |
| Multi-vendor / multi-company | Several buying houses in one install | Would require tenant scoping on every table and policy. |
| Additional analytics | Margin by buyer/style, supplier performance, on-time delivery, cohort reports | Only basic reports and an accounts summary exist. |

## 2. Merchandising: what is built and what is missing

Built (light): enquiries, styles, cost sheets with margin, quotations with expiry, staff-tracked samples, conversion to an order (MOQ applies), factory assignment on orders.

Missing:
- Tech-pack and artwork **file upload** per style (only product images are uploadable).
- **T&A calendar:** built (see ADMIN_MANUAL section 21). Still missing: buyer-visible T&A, per-buyer templates, WhatsApp/SMS alerts, a month-grid calendar view.
- **Buyer-side sample approval** in the portal (samples are internal; the buyer cannot see them).
- Revisions: a rejected quotation cannot be "cloned and revised"; staff create a new draft.
- Multi-currency accounting (the ledger is BDT only; export documents carry USD/EUR/BDT with a typed exchange rate); costs are per piece with no freight allocation, wastage or yield.
- Bill of materials per style linked to purchase orders.
- Buyer-specific product catalogue (converted styles become hidden products).

## 3. Operations and finance gaps

- Raw-material **stock** (purchase orders record receipts only; no inventory of fabric/trims).
- Export documents still missing: proforma invoice, certificate of origin, a company-level ERC setting, partial-shipment tracking. (L/C, Back-to-Back L/C, commercial invoice, packing list, EXP and B/L data sheets are built.)
- A real **general ledger**, VAT/AIT/tax, bank reconciliation, multi-currency accounting.
- HR and payroll; attendance; factory capacity planning.
- Production by process stage (cutting, sewing, finishing) and inline QC with AQL tables, photos and defect catalogue.
- Returns, customer refunds and credit notes (a payment reversal for wrong entries exists since the first review).

## 4. Platform and security improvements

- Subresource Integrity or self-hosted Bootstrap/Chart.js (no SRI today).
- Bangla-capable PDF font and ৳ glyph in dompdf (or a headless-browser PDF renderer).
- Re-encode and scan uploaded images; object storage for files.
- A key-rotation command for `APP_KEY` and a re-index command for `BLIND_INDEX_KEY`.
- Two-factor for customers, a QR code for 2FA setup, WebAuthn/passkeys, and a "sign out everywhere" session list (staff 2FA by authenticator app exists).
- Reduce guest-tracking exposure (random tracking codes only, no sequential order numbers).
- Real SMS (OTP/alerts) and WhatsApp notifications.
- Queue worker, Redis cache/session for multi-server deployment.
- Assistant: merchandising/purchasing tools, streaming, evaluation against a live model, conversation encryption.
- Notify buyers by email/SMS when a sample status changes; email on quotation expiry.
- `purchase-order` reconcile command (invoices have one; purchase orders do not).
- N+1 query sweep with a real profiler; caching for dashboards and reports.
- A reconcile command and tests on MySQL concurrency (sequences, stock, quotations).

## 5. Quality work that should come first

1. Run the migrations and the full Feature suite on a real Laravel/MySQL stack and fix what breaks.
2. Capture the screenshots for the manuals.
3. Run a load test with realistic data and read the lazy-loading warnings in the log.
4. Run `composer audit` and an external security review before handling real customer data.
5. Replace the placeholder terms page with approved text.

- Tech pack and BOM: size-wise and colour-wise consumption, supplier quotes per material, buyer-visible tech packs, file versions, thumbnails and an antivirus hook.

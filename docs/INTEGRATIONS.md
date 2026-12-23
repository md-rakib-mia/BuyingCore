# Outside services: SMS, online payment, off-site backup

Everything here is **off until you fill in the settings**. None of it was run against a real provider while the system was built (see "What is not verified").

## 1. SMS to customers

What it does: an SMS when an order changes status and when an invoice is issued. Only customers who ticked "SMS updates" on their profile, whose account is active and who have a valid Bangladesh mobile number receive anything. At most `SMS_DAILY_LIMIT` (6) messages per customer per day. The system keeps a log of *counts only* (user, kind, outcome); it never stores the number or the text. A failing gateway never stops an order or an invoice.

Settings (`.env`):

| Variable | Meaning |
|---|---|
| `SMS_DRIVER` | empty = off, `log` = write a count to the log only (for testing), `http` = post to your gateway |
| `SMS_URL` | the gateway address; must start with `https://` |
| `SMS_API_KEY`, `SMS_SENDER_ID` | from your SMS provider |
| `SMS_KEY_FIELD`, `SMS_SENDER_FIELD`, `SMS_TO_FIELD`, `SMS_MESSAGE_FIELD` | the form-field names your provider expects (defaults `api_key`, `senderid`, `number`, `message`) |
| `SMS_SUCCESS_MATCH` | optional text that must appear in the reply for a send to count as sent |

The number is sent as `8801XXXXXXXXX`. The driver is a generic "POST a form to an https URL" client, so a Bangladeshi bulk-SMS provider with such an API can be used by setting the field names. A provider with a different format (JSON body, header token) needs a small code change in `SmsService`.

## 2. Online payment (SSLCommerz)

What it does: on an **issued** invoice with a balance between BDT 10.00 and 500,000.00, the customer sees "Pay online". The full outstanding balance is paid in one go (no part payments online). After the gateway page, the customer returns to the invoice list.

How the money is protected:
- The system never trusts the browser's return or the IPN message on its own. It asks SSLCommerz's validation service for the payment (using `val_id`) and records the payment only when the reply says VALID **and** the transaction id, currency (BDT) and amount match our own record exactly and the gateway risk level is not 1.
- One attempt creates at most one payment, however many times and in whatever order the success page and the IPN arrive (checked with 6 parallel callers).
- Anything that does not match, or money that arrives after the invoice was already paid or cancelled, is **not** put on the invoice. It is held as "Needs review" in *Admin > Online payments* (needs the Payments permission) for a person to check with SSLCommerz and handle outside the system.
- Online payments appear on the invoice as method "Online (SSLCommerz)". Staff cannot choose that method by hand.

Setup:
1. Get sandbox credentials from SSLCommerz, set `SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD`, `SSLCOMMERZ_SANDBOX=true`.
2. In the SSLCommerz merchant panel set the IPN address to `https://YOUR-DOMAIN/payments/sslcommerz/ipn`. It must be reachable from the internet over https.
3. Test in the sandbox: a successful payment, a failed one, a cancelled one, and check the invoice and *Online payments* list each time.
4. Only then switch to live credentials and `SSLCOMMERZ_SANDBOX=false`.

Lost callbacks: a scheduled job (`buyingcore:reconcile-online-payments`, every 10 minutes; the scheduler must run) looks up attempts that never got a success page or IPN. It uses SSLCommerz's "transaction query by tran_id" service to find the `val_id`, then confirms through the same validation service as a callback. **The query service's request and reply format were implemented from the provider's public documentation as understood and have not been run against the sandbox**: confirm it in the sandbox before relying on it. Attempts the gateway has no payment for are closed as expired after 24 hours; attempts the gateway could not be asked about 8 times go to "Needs review".

Not modelled: refunds (do them in the SSLCommerz panel and record a payment reversal by hand), gateway fees, partial online payments.

### 2b. aamarPay (second provider)
Choose it with `PAYMENT_GATEWAY=aamarpay` and set `AAMARPAY_STORE_ID`, `AAMARPAY_SIGNATURE_KEY`, `AAMARPAY_SANDBOX=true` (aamarPay publishes public sandbox test credentials on its reference page "Sandbox Credentials"; live credentials come from aamarPay support). Both providers can be configured at once; only the one in `PAYMENT_GATEWAY` is offered, and callbacks of attempts started with the other keep working. Callback addresses: `https://YOUR-DOMAIN/payments/aamarpay/{success,fail,cancel,ipn}`. The success, fail and cancel addresses are sent with each payment; the **IPN address is given to aamarPay support** (not self-service).

How it decides: the success page and the IPN only trigger a lookup. The system asks Search Transaction (`/api/v1/trxcheck/request.php`) with our own transaction id and accepts only `status_code` 2 with `pay_status` "Successful", our transaction id, currency BDT, and `amount_bdt` equal to the invoice balance. A not-yet-paid, unknown or unreachable answer keeps the attempt waiting; an explicit failure code marks it failed; any mismatch goes to "Needs review". The reconcile job uses the same lookup.

**Unverified against the real service (documentation gaps, to test in the sandbox):** the shape of the "not found" answer; status codes other than 0, 2, 3, 7; what `risk_level` values mean (only the value 1 is treated as high risk); whether `amount_bdt` is always present; the IPN signature (documented as "signed", method not documented, so it is not used); limits, fees and refunds (not documented); cancel/fail callbacks' HTTP method (both accepted). **How to test:** on a machine with internet, set the sandbox credentials and run `php artisan buyingcore:gateway-sandbox-check aamarpay`; open the printed page, pay with the sandbox method, then run the printed `--verify=` command and read how the system judges the reply. Send me that output and I will correct anything that differs.

## 3. Off-site backup copy (S3 or S3-compatible)

Set `BACKUP_COPY_DISK=s3` and the `AWS_*` variables (`AWS_ENDPOINT` for Cloudflare R2, DigitalOcean Spaces, MinIO, etc.; set `AWS_USE_PATH_STYLE_ENDPOINT=true` if your provider needs it). Install the driver once: `composer require league/flysystem-aws-s3-v3 "^3.0"`. After each backup is copied, the system reads the remote size back; if it differs from the local file the backup is reported as failed. `php artisan buyingcore:doctor` shows what is configured (it does not contact the service).

## 4. WhatsApp: not built

WhatsApp business messaging needs a provider account and pre-approved message templates; there is nothing sensible to build before those exist. When you have a provider, `SmsService` and `Notifier` are the places to extend.

## What is not verified

Run with fakes only: SMS gateway, SSLCommerz (session start, validation, callbacks), S3. The tests prove the system's own rules (what it accepts, rejects and holds back); they cannot prove that a real provider's reply looks exactly as assumed. SSLCommerz's field names (`GatewayPageURL`, `val_id`, `currency_amount`, `risk_level`) follow its public documentation as understood when written. Do the sandbox test in section 2 before going live.

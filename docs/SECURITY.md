# BuyingCore: Security

> **Status:** every control below is read from the code. The automated tests for most of it (`tests/Feature`, see `docs/TESTING.md`) **passed on Laravel 12 with SQLite** in the build sandbox. Nothing has been run on MySQL, in a real browser, or against a real mail/AI service, and no penetration test or dependency audit was done. Treat this as a description plus unit-level evidence, not as a security certification.

## 1. Authentication

| Item | What the code does | Where |
|---|---|---|
| Sessions | Laravel session auth (`SESSION_DRIVER=file` by default). Session id is regenerated at login, OTP verification and forced password change; CSRF token regenerated at logout. | `Auth\LoginController`, `OtpController`, `PasswordChangeController` |
| Concurrent-session invalidation | `AuthenticateSession` is in the web group, so changing a password logs out other sessions. | `bootstrap/app.php` |
| Password hashing | bcrypt, 12 rounds (`BCRYPT_ROUNDS`). | `config/hashing.php` |
| Password rules | Customers: 8+ characters, letters and numbers. Anyone who can open the admin panel: 12+ characters, mixed case, letters and numbers. Max 64 characters. | `AppServiceProvider::boot`, `App\Support\PasswordRules` |
| Login timing | A dummy bcrypt hash is checked when the account does not exist, so response time does not reveal valid logins. | `LoginController` (`DUMMY_HASH`) |
| Failed-login lockout | 5 failed attempts per (login identifier + IP) in a 15-minute window; successful login clears it. The key includes the IP, so an attacker elsewhere cannot lock the real owner out. | `App\Support\LoginThrottle`, `config/buyingcore.php` (`login`) |
| Forced password change | The seeded Owner Admin and staff accounts created by the owner must change the password at first login. | `ForcePasswordChange` middleware |
| Deactivation | `EnsureAccountActive` logs out a deactivated account on its very next request, and an unverified customer. | `EnsureAccountActive` |
| Email verification | Customers verify their email with a 6-digit OTP before using the portal. | `OtpService`, `OtpController` |
| Two-factor sign-in (staff) | TOTP (RFC 6238: HMAC-SHA1, 30 s, 6 digits) with any authenticator app, for Staff, Admin and Owner Admin. After the password the account is **not** signed in; a code (or a one-time recovery code) is needed. `REQUIRE_2FA=true` forces every such account to set it up before using anything else. Customers are not covered. | `Auth\TwoFactorChallengeController`, `TwoFactorService`, `App\Support\Totp`, `RequireTwoFactor` |
| 2FA secrets and codes | The secret is stored encrypted (APP_KEY); recovery codes are stored as bcrypt hashes, shown once, removed when used. An accepted code is recorded (its time step) with an atomic update, so it cannot be used twice, even in parallel. Secrets and codes are never written to the audit log. | `TwoFactorService`, `User` casts |
| 2FA guessing limits | 5 wrong codes per account in 15 minutes from any address, plus 6 per minute per account and address; the challenge expires after 10 minutes. | `TwoFactorChallengeController`, `AppServiceProvider` (`two-factor`) |
| 2FA changes | Turning it off, or renewing recovery codes, needs the password (and a current code to turn off); it cannot be turned off while `REQUIRE_2FA=true`. The Owner Admin can reset another staff member's 2FA (lost phone) and it is audited. | `SecurityController`, `StaffController` |

### OTP design
- Code: 6 digits, valid 10 minutes, at most 5 attempts, resend not more than once per 60 seconds (`config/buyingcore.php` → `otp`).
- Only an **HMAC-SHA256 hash** of `userId|purpose|code`, keyed with `APP_KEY`, is stored (`OtpCode.code_hash`). The comparison uses `hash_equals`.
- Issuing and verifying run in a DB transaction. Every check of a pending code counts as an attempt.
- The verify/resend limiters key on the account stored **in the session** (`App\Support\PendingOtp`), never on a posted email address, so they cannot be used to probe other accounts.
- Expired codes are purged daily by `buyingcore:purge-otp`; unverified accounts weekly by `buyingcore:purge-unverified`.
- **Gap:** with `MAIL_MAILER=log` the OTP appears in `storage/logs`. That is for development only (`buyingcore:doctor` should be run before launch).

## 2. Authorization

Four layers, none skipped (details in `docs/ARCHITECTURE.md` §4):
1. Route middleware: `role:` then `permission:` (`EnsureRole`, `EnsurePermission`; a comma list means any-of).
2. Form Request `authorize()` and validation.
3. Policies and Gates (`AppServiceProvider::registerPolicies/registerGates`). There is **no `Gate::before`** bypass, so even the Owner Admin passes through `User::hasPermission()`.
4. Ownership scopes: customers query through `forCustomer` scopes, so another customer's record is **404**, not 403 (does not confirm it exists).

Roles: `owner_admin`, `admin`, `staff`, `customer`. Permissions: `orders, production, deliveries, invoices, payments, customers, products, messages, reports, audit_logs, merchandising, suppliers, qc, accounts, settings, staff`. `settings` and `staff` are owner-only. Services contain no permission checks: callers must authorize first (a deliberate convention, enforced by tests such as `AccessControlTest`).

Merchandising specifics:
- Cost sheets (`costings`, `costing_items`) and sample comments are never loaded by any customer-facing controller or view.
- A draft quotation does not exist for a buyer (404). A buyer can answer only their own sent, unexpired quotation.
- Converting a quotation creates an order, so it needs **both** `merchandising` and `orders` (route middleware and `QuotationPolicy::convert`).

## 3. Rate limits

Named limiters in `AppServiceProvider::registerRateLimiters` (values from `config/buyingcore.php` → `rate_limits`, unless fixed):

| Limiter | Limit | Key |
|---|---|---|
| `login` | 30 / minute (coarse guard; the real lockout is `LoginThrottle`) | IP |
| `register` | 10 / hour | IP |
| `password-reset` | 5 / hour | sha1(email) + IP |
| `otp-verify` | 10 / minute per account+IP, and 30 / minute per IP | session account + IP |
| `otp-resend` | 6 / hour per account+IP, and 20 / hour per IP | session account + IP |
| `order-submit` | 5 / minute (also on customer enquiry submit) | user id |
| `message-send` | 10 / minute | user id |
| `tracking-lookup` | 20 / minute | IP |
| `assistant` | 10 / minute and 200 / day | user id |

A throttled form post returns to the form with a flash message; JSON gets a 429 with `Retry-After`. The default `file` cache driver is used for counters: on a multi-server deployment use a shared cache.

## 4. Encryption and the blind index

- **Encrypted columns** (Eloquent `encrypted` cast, key `APP_KEY`): `users.phone`; `orders.delivery_address`, `orders.contact_number`; `deliveries.delivery_address`, `deliveries.contact_number`; `invoices.billing_address`; `messages.body`; `payments.notes`; `suppliers.phone/address/notes`; `purchase_orders.notes`; `purchase_payments.notes`; `qc_inspections.remarks`; `enquiries.description`; `costings.notes`; `quotations.notes`; `samples.comments` (see `docs/DATABASE.md`).
- **Not encrypted:** names, emails, order totals, statuses, dates, and **assistant conversations** (`assistant_messages.content` is plain text; questions may contain order numbers and names). Encryption protects against a stolen database dump, not against a compromised application.
- **Blind index:** encrypted phones cannot be searched, so `PhoneNumber::blindIndex()` stores `HMAC-SHA256(normalized +8801XXXXXXXXX, BLIND_INDEX_KEY)` in `users.phone_index` and `orders.contact_index`. Only an **exact** number matches. `BLIND_INDEX_KEY` must differ from `APP_KEY` (`buyingcore:doctor` checks this).
- **Consequences:** losing or changing `APP_KEY` makes every encrypted column unreadable. Changing `BLIND_INDEX_KEY` breaks phone lookups until all indexes are rebuilt (no command for that exists yet). Back both keys up **separately** from the database (`docs/BACKUP_RECOVERY.md`).

## 5. Browser protections

`SecurityHeaders` middleware adds on every web response: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera, microphone, geolocation, payment, usb off), `Cross-Origin-Opener-Policy: same-origin`, HSTS (HTTPS only, `HSTS_MAX_AGE`), and a CSP with a **per-request nonce** (`script-src 'self' 'nonce-…' https://cdn.jsdelivr.net`; `object-src 'none'`; `frame-ancestors 'self'`; `form-action 'self'`; Google Maps hosts only if `GOOGLE_MAPS_API_KEY` is set). `CSP_MODE=enforce|report|off`. Signed-in pages get `Cache-Control: no-store, private`. Inline `<script>` is not used; `style-src` still allows `'unsafe-inline'`.
- **Gap:** Bootstrap and Chart.js come from jsDelivr **without SRI hashes**.
- Blade escapes output by default; the `@money` directive wraps `e()`.
- CSV exports neutralise formula injection (`Csv::cell` prefixes cells starting with `= + - @ TAB CR`).

## 6. File security

The only upload is the **product image** (`ProductRequest`): `image`, `jpg/jpeg/png/webp`, max 2 MB, max 6000×6000, stored on the `public` disk under `products/` with a Laravel-generated random name. SVG is refused. The image is **not re-encoded** and there is no antivirus scan. No other user-supplied files are accepted. PDFs are generated on the fly (dompdf) and not stored.

## 7. Audit log

`AuditLogger::log()` writes `activity_logs` rows (actor, action, entity, sanitised metadata, IP). Sensitive keys (password, otp, token, secret, api_key, phone, contact_number, address, email, notes, body, pin, cvv) are replaced with `[redacted]`, strings are truncated to 300 characters, nesting capped at 3. `ActivityLog` throws `LogicException` on update or delete. Payments and purchase receipts/payments are append-only the same way. Viewing the log needs `audit_logs`.

## 8. Data integrity controls

- Money is integer paisa via `App\Support\Money` (no floats); sums are done in PHP, not SQL.
- Statuses, numbers, totals and actors are never mass-assignable; services use `forceFill`.
- Stock is a signed ledger. Sequence numbers come from `SequenceAllocator` (atomic counter update per type and year).
- Row locks (`lockForUpdate`) guard order, invoice, quotation and sample state changes. **Untested on MySQL** (a no-op on the SQLite used by tests).

## 9. Secret management

`.env` is git-ignored; never commit it. Secrets: `APP_KEY`, `BLIND_INDEX_KEY`, DB password, SMTP password, `GEMINI_API_KEY`, `ANTHROPIC_API_KEY`, `GOOGLE_MAPS_API_KEY` (restrict by HTTP referrer), `ADMIN_INITIAL_PASSWORD` (used once by `buyingcore:install`). Assistant keys are sent in headers (`x-goog-api-key`, `x-api-key`), never in URLs, and are redacted from assistant output. Use a least-privilege MySQL user.

## 10. Threat table

| Threat | Risk | Mitigation implemented | Residual gap |
|---|---|---|---|
| SQL injection | High | Eloquent/query builder bindings; `LIKE` input escaped in enquiry search | No raw-SQL audit has been run |
| XSS | Medium | Blade escaping, CSP with nonce, no inline scripts, user text never `{!! !!}` | `style-src 'unsafe-inline'`; CDN without SRI |
| CSRF | High | `@csrf` on every form, SameSite=lax cookie | Not browser-tested |
| Broken access control / IDOR | High | Four layers; ownership scopes return 404; policies per model | Needs the real test run |
| Brute force | Medium | `LoginThrottle`, named limiters, OTP attempt cap | `file` cache counters are per server |
| Session fixation | Medium | Session regenerated at login | none known |
| Account enumeration | Low | Dummy hash timing; OTP limiters keyed on session | Registration may still reveal an existing email |
| Data leakage at rest | High | Encrypted casts, blind index | Names/emails/totals are plaintext; key loss = data loss |
| Information disclosure by guest tracking | Medium | Guest sees status only; throttled | Sequential order numbers leak coarse status |
| Prompt injection (assistant) | Medium | Read-only whitelist, no free-text in tool results, system-prompt rules | Not tested against a live model |
| Outbound calls (SSRF) | Low | Provider URLs are fixed in `config/assistant.php`; no user-supplied URLs fetched | none known |
| File upload attack | Medium | Raster only, size/dimension limits, random name | No re-encoding or scanning |
| Mail header injection | Low | Laravel Mailable/Notification classes only | none known |
| CSV formula injection | Medium | `Csv::cell` | none known |
| Stock oversell | Medium | Check at order time | Stock-only products are **not reserved** |

## 11. Backup and recovery risks

A database dump without `APP_KEY` is unreadable for encrypted columns. Back up the `.env` secrets in a separate, access-controlled place; test a restore (`docs/BACKUP_RECOVERY.md`).

## 12. Known gaps (summary)

No QR code for 2FA setup (the key is typed in) · no 2FA for customers · no 2FA protection of the password-reset email · if the Owner Admin loses both phone and recovery codes the only fix is a database change · No SRI on CDN assets · OTP in logs when `MAIL_MAILER=log` · no re-encoding of uploaded images · guest tracking by sequential number · no key-rotation command · lockForUpdate untested on MySQL · no penetration test · no dependency audit (`composer audit` has not been run).

## Supplier portal accounts

Role `supplier` is a fifth account type, bound to one supplier through `users.supplier_id`. It has no staff permissions and cannot open `/admin` or `/account` (403). Every portal query is filtered by that supplier id; another supplier's order and drafts return 404. The AI assistant is switched off for it. It follows the 12-character password rule, must change the staff-typed temporary password at first sign-in, and is signed out on its next request when the login or the supplier is deactivated. Tests: `tests/Feature/SupplierPortalTest.php`.

## Second review (authentication, uploads, authorization)
- Reset password: the privileged-account password rule is applied only after the reset token matched, so the form gives one answer for staff, customers and unknown emails (test `SecurityHardeningTest`).
- Two-factor: setup needs the current password; confirm and disable rotate the session id and the remember-me token.
- Login: failed attempts count per identifier+IP (5 per 15 min) and per account whatever the IP (30 per 15 min, accent-folded). Trade-off: someone who knows an identifier can block sign-in for it for one window; password reset still works.
- Uploads: tech pack files are checked by extension and by content, stored on the private disk under random names, and downloaded as attachments by users with the merchandising permission only.
- Open decisions: see docs/BUILD_STATUS.md section 1k.

## Online payment and SMS
- Gateway callbacks are the only POST routes without CSRF and session (they come from the gateway). They believe nothing they receive: the payment is confirmed by calling SSLCommerz's validation service, and transaction id, currency and amount must match our own record. Throttled to 120 per minute. The IPN always answers `OK` so it cannot be used to probe transaction ids.
- Gateway URL must be https on an sslcommerz.com host. SMS URL must be https. Neither the phone number nor the message text is logged.

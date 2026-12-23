# BuyingCore: Troubleshooting

> Written from the code, not from a real incident. Start with `php artisan buyingcore:doctor`: it checks PHP version and extensions, APP_KEY, BLIND_INDEX_KEY, debug mode, HTTPS, writable folders, storage link, database, Owner Admin, mail, queue, maps and assistant settings.

## Quick reference

| Symptom | Likely cause | Fix |
|---|---|---|
| **HTTP 500, blank page** | Error hidden because `APP_DEBUG=false` | Read the newest file in `storage/logs/` (`LOG_CHANNEL=daily`). Never set `APP_DEBUG=true` on a live site. |
| 500 right after deploy | Missing `vendor/`, `APP_KEY` empty, folder not writable | `composer install --no-dev`, run `php artisan buyingcore:install`, make `storage/` and `bootstrap/cache/` writable by the web user. |
| 500 after editing `.env` | Cached config | `php artisan config:clear` (then `config:cache` if you use it). |
| "No application encryption key" | `APP_KEY` empty | `php artisan buyingcore:install` (generates it if empty). Never regenerate on a database that already has data. |
| "The MAC is invalid" / data unreadable | `APP_KEY` changed after data was written | Restore the old key. Encrypted columns cannot be recovered without it. |
| Phone search finds nothing | `BLIND_INDEX_KEY` changed or empty | Restore the original key; there is no re-index command yet. |
| **Database connection refused / access denied** | Wrong `DB_*`, MySQL stopped, user lacks rights | Check `.env`; test with `mysql -u USER -p`; `php artisan config:clear`. |
| **Migration error "Table 'suppliers' doesn't exist" / foreign key** | Migrations run out of order | Migrations are named to sort correctly (`suppliers` is `…000009`, `orders` is `…000010`). Do not rename them. On a clean dev database use `php artisan migrate:fresh --seed`. |
| Migration error "Specified key was too long" | Old MySQL/MariaDB | MySQL 8 is required. |
| Seeder says Owner Admin missing | `ADMIN_EMAIL` or `ADMIN_INITIAL_PASSWORD` empty (12+ chars, mixed case, number) | Fill them in `.env`, run `php artisan buyingcore:install` again. |
| **Product images do not show** | `public/storage` link missing | `php artisan storage:link`. On cPanel without SSH, create the symlink or copy the files (see `DEPLOYMENT_CPANEL.md`). |
| Image upload rejected | Over 2 MB, not JPG/PNG/WebP, or larger than 6000×6000 | Resize the image. SVG is refused on purpose. |
| **Mail not arriving / OTP not received** | `MAIL_MAILER=log` or SMTP settings wrong | Run `php artisan buyingcore:test-mail you@example.com`. With `log`, the mail (including the OTP) is written to `storage/logs`: development only. Check SPF/DKIM and spam folder. |
| "Could not email" notice after an action | Mail failed; the action itself is saved | The app never claims "delivered". Fix SMTP, then resend where the screen offers it. |
| **PDF is blank, "BDT" instead of ৳, Bangla broken** | dompdf cannot shape Bangla; ৳ missing in the built-in font | Known limitation. Use the HTML print view or add a Bangla-capable font (see `FUTURE_WORK.md`). |
| PDF out of memory / timeout | Very large document | Raise `memory_limit` for PHP; export a smaller range. |
| **Map not showing on tracking** | No `GOOGLE_MAPS_API_KEY`, referrer restriction wrong, CSP blocked | Without a key, tracking shows status only (by design). Check the key's HTTP-referrer list and the browser console for CSP messages. |
| **Assistant says unavailable / basic answer** | `ASSISTANT_ENABLED=false`, key or model empty, provider error, timeout | `buyingcore:doctor` shows the state. Set `ASSISTANT_PROVIDER`, the key **and** model name. Provider errors are logged (category only) and the keyword fallback answers. |
| 403 on an admin page | The account lacks that permission | Owner Admin opens Staff → the user → permissions. |
| 404 on a customer's order/enquiry/quotation | By design: not yours, or a draft quotation | Check you are signed in as the right customer. |
| **419 Page Expired** | Session or CSRF token expired, cookies blocked, `SESSION_SECURE_COOKIE=true` on plain HTTP | Reload and retry; use HTTPS in production; for local HTTP set `SESSION_SECURE_COOKIE=false`. |
| 429 "Too many attempts" | A rate limiter (see `SECURITY.md` §3) | Wait the shown time. Login lockout is 15 minutes per account+IP. |
| Locked out of admin | Forgotten password or failed-login lockout | Wait 15 minutes, or use Forgot password. Last resort: `php artisan tinker` and reset the password hash for the Owner Admin. |
| A money or quantity field is rejected | More than two decimals, a negative value, or non-numeric text | Use digits with at most two decimals and no thousands separators; quantities are whole numbers. |
| Order below MOQ rejected | Minimum order quantity is 100 pieces per line (editable in Settings) | Raise the quantity or ask the Owner to change the MOQ. |
| Quotation cannot be converted | Not accepted yet, already converted, an MOQ failure, or the account lacks `orders` | Read the message on the page; conversion needs `merchandising` **and** `orders`. A failed conversion creates nothing. |
| Sequence number gaps or duplicates after New Year | `ensure-sequences` did not run | Run `php artisan buyingcore:ensure-sequences`; check the cron job. |
| Scheduled jobs never run | No cron entry | Add `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. Check with `php artisan schedule:list`. |
| Old behaviour after code change | Cached config/routes/views | `php artisan optimize:clear`. |
| Pagination looks unstyled | Bootstrap CDN blocked | Check the browser can reach `cdn.jsdelivr.net` (CSP allows only that host). |

## Permissions on Linux

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
```
Never make the whole project writable by the web user.

## Cache commands

`php artisan config:clear`, `route:clear`, `view:clear`, `cache:clear`, or all at once with `optimize:clear`. Sessions are stored separately (`storage/framework/sessions` with the default `file` driver), so clearing the cache does not log users out.

## Useful commands that exist

`buyingcore:install`, `buyingcore:doctor`, `buyingcore:ensure-sequences`, `buyingcore:purge-otp`, `buyingcore:purge-unverified`, `buyingcore:reconcile-invoices`, `buyingcore:test-mail`.

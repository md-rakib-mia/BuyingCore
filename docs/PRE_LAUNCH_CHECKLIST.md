# BuyingCore: Pre-launch checklist

> **Status:** a checklist to do by hand. Nothing in it has been done. Tick each item only after checking it on the real server. `php artisan buyingcore:doctor` covers part of it (marked **[doctor]**).

## Configuration
- [ ] `APP_ENV=production` and `APP_DEBUG=false` **[doctor]**
- [ ] `APP_URL` is the real `https://` address **[doctor]**
- [ ] `SESSION_SECURE_COOKIE=true` **[doctor]**
- [ ] `REQUIRE_2FA=true`, and the Owner Admin has set up the authenticator app and stored the recovery codes offline **[doctor]**
- [ ] `TRUSTED_PROXIES` set if the app is behind a proxy or load balancer
- [ ] `APP_KEY` and `BLIND_INDEX_KEY` set, different from each other **[doctor]**, and **backed up separately from the database**
- [ ] `.env` not in the web root, not in git, permissions `600/640`
- [ ] `SEED_DEMO_DATA=false` and no demo users/orders exist
- [ ] `CSP_MODE=enforce`; `HSTS_MAX_AGE` set (0 only while testing a new domain)
- [ ] `LOG_CHANNEL=daily`, `LOG_LEVEL=warning`
- [ ] `TRUSTED_PROXIES` empty, or only your own proxy/load balancer

## HTTPS and server
- [ ] HTTPS works, HTTP redirects to HTTPS, certificate auto-renews
- [ ] Only `public/` is served; `https://domain/.env` and `/storage/logs` return 404/403
- [ ] `storage/` and `bootstrap/cache/` writable; nothing else writable by the web user **[doctor]**
- [ ] `public/storage` link works; a product image displays **[doctor]**
- [ ] PHP version 8.2+ and all required extensions **[doctor]**
- [ ] Cron entry for `schedule:run` exists; `php artisan schedule:list` shows eight jobs

## Accounts
- [ ] Owner Admin signed in and the initial password changed (forced at first login)
- [ ] `ADMIN_INITIAL_PASSWORD` removed from `.env` after install
- [ ] Staff accounts created with least-privilege permissions; no shared logins
- [ ] A second trusted person knows the recovery procedure

## Mail
- [ ] `MAIL_MAILER=smtp` (not `log`) **[doctor]**
- [ ] `php artisan buyingcore:test-mail you@example.com` received; SPF/DKIM set
- [ ] Registration sends an OTP email that arrives and verifies

## Authorization and data (do manually; the Feature tests passed on SQLite in the build sandbox, never on MySQL or in a browser)
- [ ] `php artisan test` run on a staging copy, failures fixed
- [ ] A customer cannot open another customer's order, invoice, enquiry or quotation (expect 404)
- [ ] A customer cannot open any `/admin` page (expect 403)
- [ ] A staff user without a permission gets 403 on that module
- [ ] Merchandising: a buyer never sees a cost sheet or a draft quotation; converting needs `merchandising` + `orders`
- [ ] MOQ message appears for 99 pieces; 100 is accepted
- [ ] An order, an invoice and a payment were created end to end on staging and the numbers match by hand

## Uploads
- [ ] Product image upload accepts JPG/PNG/WebP up to 2 MB and refuses SVG and larger files
- [ ] Nginx/Apache `client_max_body_size` / `upload_max_filesize` allow 2 MB

## Errors and pages
- [ ] A missing URL shows the 404 page; force an error on staging and confirm no stack trace is shown
- [ ] Terms page (`/terms`) contains real text: it is a **placeholder** in the build
- [ ] Company name, address, phone, invoice footer set in Settings
- [ ] PDF invoice and challan open; note that PDFs print "BDT" and cannot shape Bangla

## Backup and recovery
- [ ] First database backup taken and **restored on another machine successfully**
- [ ] `storage/app/public` backed up
- [ ] Backup is encrypted and stored off the server; retention agreed
- [ ] Restore procedure in `BACKUP_RECOVERY.md` and `BACKUP_RESTORE.md` read by two people
- [ ] `php artisan buyingcore:backup` and `buyingcore:backup:verify` both succeed on the real server (grants for the scratch database given)
- [ ] `BACKUP_ALERT_EMAIL` set and a failure email actually received once (break the DB password temporarily on staging)
- [ ] Uploaded files and `.env` are backed up too (the database backup does not contain them)

## Optional services
- [ ] Google Maps key restricted by HTTP referrer (or left empty)
- [ ] Assistant: enabled only after a key, model name and a live test; provider spending limit set

## Sign-off
Date: ________  Checked by: ________  Open issues: ________

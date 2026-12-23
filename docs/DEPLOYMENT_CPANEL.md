# BuyingCore: Deployment on cPanel shared hosting

> **Status:** written from the code and common cPanel practice. **No deployment has been performed.** Shared hosting varies; check your host's PHP version (8.2+), `exec`/symlink policy and cron support first. Run `php artisan buyingcore:doctor` after every deployment.

## 0. Requirements

PHP 8.2+ with `mbstring, openssl, fileinfo, ctype, json, tokenizer, xml, dom, curl, pdo_mysql` (and `gd` if you want PDF images), MySQL 8 (MariaDB is untested), Composer (or a way to upload `vendor/`), SSL certificate, cron. Pick PHP 8.2+ in cPanel → **MultiPHP Manager**.

## 1. Directory layout

The web server must serve **only `public/`**. Keep the application outside the web root:

```
/home/USER/
├── buyingcore/            ← whole project (app, bootstrap, config, vendor, storage, .env …)
└── public_html/           ← document root of the domain
    ├── index.php          ← from buyingcore/public/index.php (paths edited, see below)
    ├── .htaccess
    ├── css/  js/          ← from buyingcore/public/
    └── storage -> /home/USER/buyingcore/storage/app/public   (symlink)
```

Edit `public_html/index.php` so the two `require` paths point at the project folder:
```php
if (file_exists($maintenance = __DIR__.'/../buyingcore/storage/framework/maintenance.php')) { require $maintenance; }
require __DIR__.'/../buyingcore/vendor/autoload.php';
(require_once __DIR__.'/../buyingcore/bootstrap/app.php')->handleRequest(Request::capture());
```
(The stock file uses `__DIR__.'/../vendor/…'` and `__DIR__.'/../bootstrap/app.php'`.) Use a subdomain document root pointing at `buyingcore/public` instead if cPanel lets you set it: that avoids all file copying.

## 2A. Deployment with SSH (preferred)

```bash
cd ~
# upload and unzip the project into ~/buyingcore, then:
cd buyingcore
composer install --no-dev --optimize-autoloader
cp .env.example .env && nano .env      # see section 3
php artisan buyingcore:install --optimize   # run twice if the first run writes keys
php artisan buyingcore:doctor
```
Create the storage link (if symlinks are allowed): `ln -s ~/buyingcore/storage/app/public ~/public_html/storage` (or `php artisan storage:link` when `public/` is the document root).

## 2B. Deployment without SSH

1. On your own computer: `composer install --no-dev --optimize-autoloader`, copy `.env.example` to `.env` and fill it in (leave `APP_KEY` and `BLIND_INDEX_KEY` empty only if you can run the installer; otherwise generate them locally with `php artisan key:generate` and `php -r "echo bin2hex(random_bytes(32));"`).
2. Upload the whole project (including `vendor/`) as a zip via **File Manager** into `/home/USER/buyingcore` and extract it. Upload `public/` contents into `public_html` and edit `index.php` as above.
3. Create the database (section 4) and import the schema. Without SSH you cannot run `php artisan migrate`: either run `php artisan migrate --force --seed` locally against the remote database (if your host allows remote MySQL) or use a cPanel **Terminal** if present. If neither exists, this application cannot be installed on that host (there is no web installer, by design: nothing installer-related is reachable from the web).
4. Create the storage link as a symlink via File Manager (not available on every host) or copy `storage/app/public/*` into `public_html/storage/` (then new uploads will not appear automatically; re-copy or ask the host for symlink support).

## 3. Environment configuration (`~/buyingcore/.env`)

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
SESSION_SECURE_COOKIE=true
LOG_CHANNEL=daily
DB_HOST=localhost  DB_PORT=3306  DB_DATABASE=cpuser_buyingcore  DB_USERNAME=cpuser_bc  DB_PASSWORD=…
MAIL_MAILER=smtp  MAIL_HOST=…  MAIL_PORT=587  MAIL_USERNAME=…  MAIL_PASSWORD=…  MAIL_FROM_ADDRESS=no-reply@your-domain.example
ADMIN_EMAIL=…  ADMIN_INITIAL_PASSWORD=…        # 12+ chars, mixed case, number
SEED_DEMO_DATA=false
QUEUE_CONNECTION=sync                          # no worker needed
TRUSTED_PROXIES=                               # set only if behind a proxy you control
```
Protect `.env`: it must be **outside** the document root (it is, in the layout above). cPanel database names and users are prefixed with the account name.

## 4. MySQL

cPanel → **MySQL Databases**: create the database, create a user, add the user to the database with all privileges. Collation `utf8mb4_unicode_ci`.

## 5. Migrations

`php artisan migrate --force` is run by `buyingcore:install`. Do not rename migration files (ordering matters: `suppliers` before `orders`).

## 6. Permissions

Folders `755`, files `644`; `storage/` and `bootstrap/cache/` writable by your account (`775`/`664` if the web server runs as another user). Never use `777`. `.env` `600` or `640`.

## 7. SSL

cPanel → **SSL/TLS Status** → run AutoSSL (Let's Encrypt) for the domain. Force HTTPS (cPanel "Force HTTPS Redirect" or a redirect in `.htaccess`). The app sends HSTS only over HTTPS (`HSTS_MAX_AGE`, default one year; set `0` while testing a new domain).

## 8. Cron (scheduler)

cPanel → **Cron Jobs**, every minute:
```
* * * * * cd /home/USER/buyingcore && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```
(Use the PHP 8.2 CLI path your host gives, e.g. `/opt/cpanel/ea-php82/root/usr/bin/php`.) Scheduled jobs: `buyingcore:ensure-sequences` daily 00:10, `buyingcore:reconcile-invoices` daily 01:00, `buyingcore:purge-otp` daily 02:00, `buyingcore:purge-unverified` Sunday 02:30.

## 9. Storage

Product images are in `storage/app/public/products`; the symlink exposes them. Include `storage/app/public` in backups.

## 10. Updating

Back up first (`BACKUP_RECOVERY.md`) → upload the new code (keep `.env` and `storage/`) → `composer install --no-dev --optimize-autoloader` → `php artisan migrate --force` → `php artisan optimize:clear` (or `buyingcore:install --optimize`) → `php artisan buyingcore:doctor`.

## 11. Troubleshooting

| Problem | Check |
|---|---|
| 500 error | `storage/logs/laravel-*.log`; PHP version; `vendor/` present; `.env` readable |
| White page after moving `index.php` | The two `require` paths |
| Images missing | Storage symlink / copied files |
| 403 / 404 on every route | `.htaccess` missing in the document root, `mod_rewrite` off |
| Mail fails | Host blocks outbound SMTP port; use the host's SMTP |
| `php artisan` not found / wrong PHP | Use the full PHP 8.2 binary path |
See also `docs/TROUBLESHOOTING.md` and `docs/PRE_LAUNCH_CHECKLIST.md`.

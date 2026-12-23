# BuyingCore: Deployment on an Ubuntu VPS (Nginx + PHP-FPM + MySQL)

> **Status:** written from the code and standard Ubuntu/Laravel practice. **Not executed on a real server** (the application itself ran under `php artisan serve` with SQLite in a sandbox; no web server, MySQL, TLS or cron was tested). Replace `example.com`, `deploy`, and passwords. Package names assume Ubuntu 22.04/24.04; PHP 8.2+ may need the `ondrej/php` PPA on 22.04.

## 1. Server preparation

```bash
sudo apt update && sudo apt upgrade -y
sudo adduser deploy && sudo usermod -aG sudo deploy        # then log in as deploy, disable root SSH login
sudo ufw allow OpenSSH && sudo ufw allow 'Nginx Full' && sudo ufw enable
```

## 2. Install the stack

```bash
sudo apt install -y nginx mysql-server unzip git curl
sudo apt install -y php8.2-fpm php8.2-cli php8.2-mysql php8.2-mbstring php8.2-xml php8.2-curl php8.2-gd php8.2-zip php8.2-intl
# Composer
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
```
Required extensions are the ones checked by `buyingcore:doctor`: mbstring, openssl, fileinfo, ctype, json, tokenizer, xml, dom, curl, pdo_mysql (gd optional).

## 3. MySQL

```bash
sudo mysql_secure_installation
sudo mysql
```
```sql
CREATE DATABASE buyingcore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'buyingcore'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT ALL PRIVILEGES ON buyingcore.* TO 'buyingcore'@'localhost';
FLUSH PRIVILEGES;
```
Keep MySQL bound to `127.0.0.1` (default).

## 4. Application

```bash
sudo mkdir -p /var/www/buyingcore && sudo chown deploy:deploy /var/www/buyingcore
cd /var/www/buyingcore
# put the project here (git clone, or upload the zip and unzip)
composer install --no-dev --optimize-autoloader
cp .env.example .env && nano .env      # APP_ENV=production, APP_DEBUG=false, APP_URL=https://example.com, DB_*, MAIL_*, ADMIN_*
php artisan buyingcore:install --optimize    # run twice if the first run writes the keys
php artisan buyingcore:doctor
```
Back up `APP_KEY` and `BLIND_INDEX_KEY` immediately (`BACKUP_RECOVERY.md`).

## 5. Permissions

```bash
sudo chown -R deploy:www-data /var/www/buyingcore
sudo find /var/www/buyingcore -type d -exec chmod 755 {} \;
sudo find /var/www/buyingcore -type f -exec chmod 644 {} \;
sudo chgrp -R www-data storage bootstrap/cache && sudo chmod -R ug+rwX storage bootstrap/cache
sudo chmod 640 .env
```
Only `storage/` and `bootstrap/cache/` are writable by the web user.

## 6. Nginx

`/etc/nginx/sites-available/buyingcore`:
```nginx
server {
    listen 80;
    server_name example.com www.example.com;
    root /var/www/buyingcore/public;
    index index.php;
    client_max_body_size 4M;                 # product images are limited to 2 MB

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
    location ~ /\.(?!well-known).* { deny all; }
}
```
```bash
sudo ln -s /etc/nginx/sites-available/buyingcore /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```
The app sets its own security headers (`SecurityHeaders` middleware); do not duplicate a different CSP in Nginx.

## 7. HTTPS

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d example.com -d www.example.com
sudo systemctl status certbot.timer        # automatic renewal
```
Keep `SESSION_SECURE_COOKIE=true`. If Nginx sits behind a load balancer you control, set `TRUSTED_PROXIES` to its address (never `*` on an open network).

## 8. PHP-FPM tuning (small VPS)

In `/etc/php/8.2/fpm/pool.d/www.conf` start with `pm = ondemand`, `pm.max_children = 10`. In `php.ini`: `memory_limit = 256M` (PDF generation), `upload_max_filesize = 4M`, `post_max_size = 8M`, `expose_php = Off`. Reload with `sudo systemctl reload php8.2-fpm`. These numbers are starting points; no load test has been run.

## 9. Scheduler

```bash
sudo -u deploy crontab -e
```
```
* * * * * cd /var/www/buyingcore && php artisan schedule:run >> /dev/null 2>&1
```
Jobs: `ensure-sequences` 00:10, `reconcile-invoices` 01:00, `purge-otp` 02:00 daily; `purge-unverified` Sunday 02:30. `QUEUE_CONNECTION=sync` means **no queue worker** is required. If you switch to `database` or `redis`, run a worker under systemd/Supervisor.

## 10. Backups

Nightly cron for the database and `storage/app/public`, stored off the server, plus the key file kept separately. Commands and the restore test are in `BACKUP_RECOVERY.md`.

## 11. Deploy a new version and roll back

```bash
cd /var/www/buyingcore
php artisan down --retry=60
# 1. backup (database dump)
git pull   # or upload the new release
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
php artisan buyingcore:doctor
```
**Rollback:** `php artisan down`, check out the previous release (`git checkout <tag>`), `composer install --no-dev`, clear caches. The migrations have `down()` methods, but rolling a migration back can destroy data: prefer **restoring the pre-deploy database dump** when a release added tables or columns. Keep the last two releases and the matching dump.

## 12. Logs and monitoring

`storage/logs/laravel-*.log` (14 days, `LOG_DAILY_DAYS`), `/var/log/nginx/error.log`, `/var/log/php8.2-fpm.log`. Rotate and watch disk space. Consider uptime monitoring on the home page.

## 13. Final checks

Work through `docs/PRE_LAUNCH_CHECKLIST.md`.

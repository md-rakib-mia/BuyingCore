======================================
	  BuyingCore Project Local Setup Guide
	======================================

Note: Before starting, check if a composer.lock file exists in the project root.
If it causes dependency or version conflicts in your environment, delete it and run a fresh install.

Prerequisites:

~ PHP >= 8.2 with extensions: openssl, mbstring, ctype, json, tokenizer, xml, dom, curl, fileinfo, gd, pdo_mysql (and pdo_sqlite for running tests)
~ Composer 2
~ MySQL 8.0+ (or MariaDB) with an empty database created (e.g., buyingcore)
~ Terminal / Git Bash access (no web installer)

Steps to Run:

1. Open terminal inside the project directory:
cd /path/to/buyingcore

2. Install PHP dependencies:
composer install

3. Set up environment file:
cp .env.example .env

Open .env and set:
~ DB_DATABASE, DB_USERNAME, DB_PASSWORD
~ ADMIN_EMAIL, ADMIN_USERNAME, ADMIN_INITIAL_PASSWORD (at least 12 characters, mixed case, and a number)
~ APP_URL (e.g., http://127.0.0.1:8000 or http://<your-ipv4>:8000 for Wi-Fi access) and SESSION_SECURE_COOKIE=false for local HTTP
~ MAIL_MAILER=log and LOG_LEVEL=debug (to save local OTP and test emails in storage/logs)

4. Run BuyingCore installer (twice):
php artisan buyingcore:install
php artisan buyingcore:install

5. Prepare logs, storage link & run health check:
mkdir -p storage/logs
php artisan storage:link
php artisan config:clear
php artisan buyingcore:doctor

6. Start Local Development Server:
php artisan serve
(Or for Wi-Fi access: php artisan serve --host=0.0.0.0 --port=8000)

Viewing Local OTP / Email Logs (when MAIL_MAILER=log & LOG_LEVEL=debug):

~ Send test mail: php artisan buyingcore:test-mail test@example.com
~ View latest logs: tail -n 50 storage/logs/laravel-*.log
~ Filter 6-digit OTP codes: grep -E -o "\b[0-9]{6}\b" storage/logs/laravel-*.log | tail -n 5

Default Admin Credentials:

~ Email: Set via ADMIN_EMAIL in .env (or username set via ADMIN_USERNAME)
~ Password: Set via ADMIN_INITIAL_PASSWORD in .env (forced to change on first login)

Notes:

~ Back up both APP_KEY and BLIND_INDEX_KEY from .env; losing either makes encrypted data unreadable.
~ Set SEED_DEMO_DATA=true only for local/development testing.
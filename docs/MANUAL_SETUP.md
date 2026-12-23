# BuyingCore: Manual Setup (XAMPP / Laragon)

> **Status:** written from the code and standard Laravel practice. These steps have **not** been executed end to end. If a step fails, `docs/TROUBLESHOOTING.md` lists the usual causes.
> *বাংলা নোট:* প্রতিটি ধাপের পাশে সংক্ষিপ্ত বাংলা ব্যাখ্যা দেওয়া আছে। কমান্ড ও ফাইলের নাম ইংরেজিতেই থাকবে।

## 1. What you need / কী কী লাগবে

| Item | Version | Bangla note |
|---|---|---|
| PHP | 8.2 or newer | XAMPP 8.2+ বা Laragon (PHP 8.2+) নিন |
| MySQL | 8.0 | XAMPP-এ MariaDB থাকে; এই প্রজেক্ট MySQL 8 ধরে লেখা, তাই Laragon-এর MySQL 8 ভালো |
| Composer | 2.x | PHP প্যাকেজ ইনস্টল করার টুল |
| Git (optional) | any | কোড ক্লোন করতে |

PHP extensions (the doctor command checks them): `mbstring`, `openssl`, `fileinfo`, `ctype`, `json`, `tokenizer`, `xml`, `dom`, `curl`, `pdo_mysql`; `gd` is optional (PDF images). The tests also need `pdo_sqlite`.
*বাংলা:* XAMPP-এ `php.ini` খুলে `extension=gd`, `extension=fileinfo`, `extension=curl` ইত্যাদির আগের `;` তুলে দিন, তারপর Apache restart করুন।

## 2. Get the code / কোড নিন

Unzip `BuyingCore-v1.0.0.zip` into `C:\xampp\htdocs\buyingcore` (XAMPP) or `C:\laragon\www\buyingcore` (Laragon). Open a terminal in that folder.

## 3. Install PHP packages / প্যাকেজ ইনস্টল

```bash
composer install
```
*বাংলা:* এতে `vendor/` ফোল্ডার তৈরি হবে। ইন্টারনেট লাগবে।

## 4. Create the database / ডাটাবেস তৈরি

In phpMyAdmin or the MySQL console:
```sql
CREATE DATABASE buyingcore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'buyingcore'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL PRIVILEGES ON buyingcore.* TO 'buyingcore'@'localhost';
FLUSH PRIVILEGES;
```
*বাংলা:* লোকাল পরীক্ষায় `root` ব্যবহার করা যায়, কিন্তু আসল সার্ভারে আলাদা সীমিত অধিকারের ইউজার বানান।

## 5. Environment file / .env তৈরি

```bash
cp .env.example .env          # Windows: copy .env.example .env
```
Edit `.env`:

| Key | Local value | Bangla note |
|---|---|---|
| `APP_ENV` | `local` | লোকালে `local`, লাইভ সার্ভারে `production` |
| `APP_DEBUG` | `true` (local only) | লাইভে অবশ্যই `false` |
| `APP_URL` | `http://localhost/buyingcore/public` or `http://buyingcore.test` | Laragon-এ auto `*.test` ডোমেইন পাওয়া যায় |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | as created in step 4 | |
| `SESSION_SECURE_COOKIE` | `false` on plain HTTP | HTTP-তে `true` থাকলে লগইন টিকবে না |
| `MAIL_MAILER` | `log` for local tests | মেইল (OTP সহ) `storage/logs`-এ লেখা হবে, শুধু ডেভেলপমেন্টের জন্য |
| `ADMIN_EMAIL`, `ADMIN_INITIAL_PASSWORD` | your email; 12+ chars, upper and lower case, a number | প্রথম লগইনে পাসওয়ার্ড বদলাতে বাধ্য করা হবে |
| `SEED_DEMO_DATA` | `true` for sample customers/orders (local only) | লাইভে কখনো `true` নয় |

## 6. Keys and first install / চাবি তৈরি ও ইনস্টল

```bash
php artisan buyingcore:install
php artisan buyingcore:install
```
- The **first run** writes `APP_KEY` and `BLIND_INDEX_KEY` into `.env` if they are empty, then asks you to run it again. The **second run** migrates the database, seeds settings, categories, sequences and the Owner Admin, creates the `public/storage` link and verifies the data.
- *বাংলা:* প্রথমবার চাবি তৈরি হয়, দ্বিতীয়বার ডাটাবেস ও অ্যাডমিন তৈরি হয়। দুটোই চালাতে হবে।
- Options: `--no-seed`, `--skip-link`, `--optimize` (production caching).
- To generate keys by hand: `php artisan key:generate` and `php -r "echo bin2hex(random_bytes(32));"` for `BLIND_INDEX_KEY` (must be different from `APP_KEY`).
- **Back up `APP_KEY` and `BLIND_INDEX_KEY` now.** Losing `APP_KEY` makes encrypted data unreadable (`docs/BACKUP_RECOVERY.md`).

## 7. Check and run / চেক ও চালু

```bash
php artisan buyingcore:doctor     # read-only health check
php artisan serve                 # http://127.0.0.1:8000
```
With XAMPP/Laragon you may instead point Apache's document root (or a virtual host) at the **`public`** folder. Do not expose the project root.
Open `/admin`, sign in with `ADMIN_EMAIL` and `ADMIN_INITIAL_PASSWORD`, and choose a new password when asked.

## 8. Admin configuration / অ্যাডমিন সেটিংস

Sign in as Owner Admin → **Settings** (company details, minimum order quantity, invoice defaults) → **Staff** (create staff with only the permissions they need). Change the default MOQ (100) only if the business rule changes.
*বাংলা:* Settings থেকে কোম্পানির তথ্য ও MOQ ঠিক করুন; Staff থেকে কর্মী যোগ করে শুধু প্রয়োজনীয় অনুমতি দিন।

## 9. SMTP (real email) / ইমেইল

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.your-provider.example
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_SCHEME=smtp          # STARTTLS on 587; use smtps for implicit TLS on 465
MAIL_FROM_ADDRESS=no-reply@your-domain.example
```
Test: `php artisan buyingcore:test-mail you@example.com`. *বাংলা:* OTP ও অর্ডার ইমেইল পাঠাতে আসল SMTP লাগবে; টেস্ট কমান্ডে নিজের ঠিকানায় পাঠিয়ে দেখুন।

## 10. Google Maps (optional) / ম্যাপ

Create a Maps JavaScript API key in Google Cloud, restrict it by **HTTP referrer** to your domain, and set `GOOGLE_MAPS_API_KEY`. Without it the tracking page shows status only (this is intentional). *বাংলা:* কী না দিলে ম্যাপ দেখাবে না, শুধু স্ট্যাটাস দেখাবে।

## 11. AI assistant (optional) / এআই সহকারী

Off by default. To turn on, set in `.env`:
- **Gemini:** `ASSISTANT_ENABLED=true`, `ASSISTANT_PROVIDER=gemini`, `GEMINI_API_KEY=...`, `GEMINI_MODEL=<a model name from your Google AI account>`.
- **Anthropic:** `ASSISTANT_ENABLED=true`, `ASSISTANT_PROVIDER=anthropic`, `ANTHROPIC_API_KEY=...`, `ANTHROPIC_MODEL=<a model name from your Anthropic account>`.
Model names are deliberately **not** defaulted. No live call has been tested; without a key the assistant answers common questions from keywords. See `docs/ASSISTANT.md`. *বাংলা:* কী ও মডেলের নাম না দিলে সহকারী শুধু কীওয়ার্ড-ভিত্তিক সাধারণ উত্তর দেবে।

## 12. Storage / ছবি সংরক্ষণ

Product images go to `storage/app/public/products` and are served through the `public/storage` link:
```bash
php artisan storage:link
```
*বাংলা:* এটি না থাকলে পণ্যের ছবি দেখা যাবে না। Windows-এ লিংক বানাতে অ্যাডমিন টার্মিনাল লাগতে পারে।

## 13. Scheduler (optional locally) / শিডিউলার

Production needs one cron entry (see `DEPLOYMENT_VPS.md`). Locally run `php artisan schedule:work` in a terminal to keep the daily jobs running.

## 14. Run the tests / টেস্ট

```bash
php artisan test
```
Requires `pdo_sqlite`. In the build sandbox the whole suite passed (658 tests, SQLite); it has not been run on MySQL (`docs/TESTING.md`).

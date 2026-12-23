# Backup and restore

A backup you have never restored is only a hope. BuyingCore therefore ships **two** commands.

| Command | What it does | Runs |
|---|---|---|
| `php artisan buyingcore:backup` | Dumps the database to `storage/app/backups/buyingcore-YYYYMMDD-HHMMSS.sql.gz` (SQLite: `.sqlite.gz`), writes a `.sha256` file next to it, deletes backups older than `BACKUP_KEEP_DAYS` (never below `BACKUP_KEEP_MIN` files) | nightly 03:15 by the scheduler |
| `php artisan buyingcore:backup:verify [file] [--counts]` | Restores the newest (or the given) backup into a scratch database `<db>_restore_check`, checks the checksum, the gzip stream, that **every live table exists in the restore**, and that the data is not empty; then drops the scratch database | every Sunday 04:15 |

Both need the one cron line from the deployment guide (`schedule:run` every minute).
A failure is logged, makes the command exit non-zero and, if `BACKUP_ALERT_EMAIL` is set, sends an email
that contains no data. `php artisan buyingcore:doctor` warns when the newest backup is older than
`BACKUP_MAX_AGE_HOURS` (36) or missing.

## What you must still do yourself

1. **Copy backups off the server.** A backup on the same disk dies with that disk. Either set
   `BACKUP_COPY_DISK=s3` (needs `composer require league/flysystem-aws-s3-v3` and an `s3` disk in
   `config/filesystems.php`; this path is **not** exercised by the tests) or pull the folder to another
   machine with `rsync`/`scp` from a second server.
2. **Back up the uploaded files** (`storage/app/public`, `storage/app/private`) and your `.env`
   (it holds `APP_KEY`). Without the same `APP_KEY` every encrypted column (phones, comments, 2FA
   secrets) in a restored database is unreadable.
3. **Treat backups as secrets.** They contain every customer and financial record. The folder is created
   `0750`, files `0600`, with a deny-all `.htaccess`. Make sure the web server never serves `storage/`.
4. **Give the database user the right to create the scratch database** for the weekly check:
   `GRANT CREATE, DROP ON \`<db>_restore_check\`.* TO 'user'@'host';` (plus ALL on that schema for the
   import). If you cannot, the check fails loudly (it never pretends); restore by hand as below.
5. **Do the restore drill once on a spare machine** before launch and write down how long it took.

## Requirements

`mysqldump` and `mysql` (or MariaDB's `mariadb-dump`/`mariadb`) on `PATH`, or set
`BACKUP_DUMP_BINARY` / `BACKUP_MYSQL_BINARY` in `.env`. Shared hosting often has them under
`/usr/bin`. The database password is handed to them through a temporary `0600` option file, not on the
command line.

## Restoring by hand (disaster recovery)

```bash
# 1. Maintenance mode
php artisan down

# 2. Check the file first
sha256sum -c storage/app/backups/buyingcore-20261019-031501.sql.gz.sha256

# 3. Load it into an EMPTY database (a new one is safest)
mysql -e 'CREATE DATABASE buyingcore_restored CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
gunzip -c storage/app/backups/buyingcore-20261019-031501.sql.gz | mysql buyingcore_restored

# 4. Point .env DB_DATABASE at it, then
php artisan buyingcore:doctor
php artisan up
```

Never restore over the live database while the site is up. SQLite: `gunzip -c file.sqlite.gz > database.sqlite`.

## What was and was not verified

Verified by running it: backup and restore on SQLite and on MariaDB 10.11 (real `mysqldump` and
`mysql` processes), a database password containing `"`, `\`, `#` and a space, truncated and tampered
files being rejected, pruning rules, the alert email, the doctor line, the schedule entries.
**Not** verified: real MySQL 8 (`--no-tablespaces` is added automatically when the client supports it),
S3 copy, a database larger than a few MB, a shared-hosting `PATH`.

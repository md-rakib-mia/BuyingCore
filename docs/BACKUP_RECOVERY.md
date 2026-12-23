# BuyingCore: Backup and recovery

> **Update:** the application now has its own backup commands (`buyingcore:backup`, `buyingcore:backup:verify`) that were run against SQLite and MariaDB. Start with [`BACKUP_RESTORE.md`](BACKUP_RESTORE.md). This older page remains useful for the parts the commands do not do: **encrypting** the off-server copy with gpg, backing up **uploaded files** and keys, and the written recovery plan. Its shell script is untested.

> **Status:** procedure written from the code and standard MySQL practice. **No backup or restore has been performed.** The only way to know a backup works is to restore it: do the test in §6 before launch.

## 1. What must be backed up

| Item | Where | Why |
|---|---|---|
| MySQL database | `DB_DATABASE` | All business data |
| Product images | `storage/app/public/` | Not in the database |
| **`APP_KEY`** | `.env` | Without it every **encrypted column is permanently unreadable** (phones, addresses, message bodies, notes, quotation and sample text) |
| **`BLIND_INDEX_KEY`** | `.env` | Without it phone-number lookup fails and cannot be rebuilt (no re-index command exists) |
| `.env` (rest) | project root | DB, mail and API settings |
| Code | git / release zip | Can be redeployed; keep the release that matches the data |

Not needed: `vendor/`, `storage/framework/cache`, sessions, logs (keep logs if you need an audit trail beyond the `activity_logs` table).

## 2. Key protection

- Store `APP_KEY` and `BLIND_INDEX_KEY` in a password manager or an offline sealed copy, **separately from the database dumps**. A dump plus the keys together defeat the encryption, so restrict who can read both.
- Never rotate `APP_KEY` on a live database. There is no key-rotation command; rotating needs a custom re-encryption script.
- Record the keys' existence in the handover notes of the business owner.

## 3. Database backup (daily)

```bash
#!/bin/bash
# /usr/local/bin/bc-backup.sh  (chmod 700)
set -euo pipefail
STAMP=$(date +%F_%H%M)
DEST=/var/backups/buyingcore
mkdir -p "$DEST"
mysqldump --single-transaction --routines --triggers -u buyingcore -p"$DB_PASS" buyingcore \
  | gzip \
  | gpg --batch --yes --symmetric --cipher-algo AES256 --passphrase-file /root/.bc-backup-pass \
  > "$DEST/db_$STAMP.sql.gz.gpg"
tar -C /var/www/buyingcore/storage/app -czf - public \
  | gpg --batch --yes --symmetric --cipher-algo AES256 --passphrase-file /root/.bc-backup-pass \
  > "$DEST/files_$STAMP.tar.gz.gpg"
find "$DEST" -type f -mtime +30 -delete
```
Cron: `30 3 * * * DB_PASS=… /usr/local/bin/bc-backup.sh`. Prefer a `~/.my.cnf` (mode 600) over a password on the command line. `age` can replace `gpg`. On cPanel use **Backup** plus a `mysqldump` cron job; cPanel's own full backup also contains `.env`.

## 4. Off-site copy and retention

Copy the encrypted files off the server every night (another machine, object storage, or a cloud drive) with `rsync`/`rclone`. Suggested retention: 7 daily, 4 weekly, 12 monthly. Keep the passphrase file **not** on the same server as the only copy. Delete expired backups: they contain customer data.

## 5. Restore procedure

1. Put the site in maintenance mode: `php artisan down`.
2. Decrypt and restore the database into an **empty** database:
```bash
gpg --batch --passphrase-file /root/.bc-backup-pass -d db_YYYY-MM-DD_HHMM.sql.gz.gpg | gunzip | mysql -u buyingcore -p buyingcore
```
3. Restore images: `gpg … -d files_….tar.gz.gpg | tar -xz -C /var/www/buyingcore/storage/app`.
4. Make sure `.env` contains the **original** `APP_KEY` and `BLIND_INDEX_KEY`.
5. `php artisan migrate --force` (applies migrations newer than the backup), `php artisan optimize:clear`, `php artisan storage:link` if the link is missing.
6. `php artisan up`.

## 6. Restore verification (do this before launch and after each major change)

On a spare machine/VM, restore the latest backup, then:
```bash
php artisan buyingcore:doctor            # database, schema and Owner Admin checks
php artisan buyingcore:reconcile-invoices   # should report invoices already consistent
```
and check by hand: sign in as the Owner Admin; open an order and confirm the **delivery address and phone display readable text** (proves `APP_KEY`); search a customer by their exact phone number in Customers (proves `BLIND_INDEX_KEY`); open an invoice and compare the total with the payments; open a product image; confirm the newest order number is the one expected and that creating a new order continues the sequence. Record the date and who did it.

## 7. Recovery risks

| Risk | Consequence | Mitigation |
|---|---|---|
| `APP_KEY` lost or changed | Encrypted data unrecoverable | Separate key backup; never regenerate on live data |
| `BLIND_INDEX_KEY` lost | Phone lookups fail | Same |
| Backup never tested | May not restore | §6 |
| Backups on the same server | Lost with the server | Off-site copy |
| Unencrypted backups | Customer data exposure | gpg/age encryption |
| Restore over a live database | Data overwritten | Restore into an empty database first |
| Number sequences after restore | Duplicate numbers if sequences were behind | The sequence table is in the dump; `ensure-sequences` only creates missing years |

## 8. Disaster recovery targets (suggested, adjust to the business)

Recovery point objective: 24 hours (nightly backup; use binary logs if less is needed). Recovery time objective: a few hours with a rehearsed procedure.

# Security and operations notes

## Daily and weekly
- **Daily (first month):** open the Audit log; look for repeated `auth.login_failed`, `auth.2fa_*` and `payment.online_review` entries. Check that last night's backup file exists (`buyingcore:doctor` shows its age).
- **Weekly:** `php artisan buyingcore:backup:verify` runs by itself on Sundays and mails a failure notice if `BACKUP_ALERT_EMAIL` is set; check the mail arrives (send a test). Restore a backup into a scratch database once a month and open it.
- **Monthly:** `composer audit` (needs Composer and internet) and update patch versions of Laravel and dompdf on staging first; review staff accounts and remove leavers (deactivate; do not delete).

## Alerts that exist today
Backup failure mail (only if `BACKUP_ALERT_EMAIL` set); T&A overdue digest; doctor warnings. **No alert exists** for failed SMS, stuck online payments (they appear in *Admin > Online payments*), queue backlog (queue is `sync`), disk space, or error spikes. Until you add monitoring (an uptime check on the home page and a disk-space alert from your host are the minimum), a person must look.

## Secrets
`.env` has mode 600/640, outside the web root, never in git or zip. `APP_KEY` and `BLIND_INDEX_KEY` are stored separately from database backups. Change SMTP, database and gateway passwords when someone with access leaves. Never paste `.env` into a chat or ticket.

## Incident response (short)
1. **Suspected account takeover:** deactivate the user (Admin > Staff), reset 2FA only after confirming identity in person, change their password, review the Audit log for their actions.
2. **Suspected data leak or lost server:** take the site down (`php artisan down`), keep logs, rotate database and SMTP passwords, do **not** rotate `APP_KEY` (there is no re-encryption command; see `BACKUP_RECOVERY.md`), restore from a known-good backup if data was altered, tell affected customers as required by law.
3. **Payment problem:** do not edit rows by hand. Look at *Admin > Online payments*, compare with the SSLCommerz panel, and record any correction as a normal payment or payment reversal so the audit trail stays.
4. Write down time, what was seen, what was done, who was told.

## Not in place (needs infrastructure or decisions)
Application-level backup encryption and off-site retention, queue worker supervision (not needed while `QUEUE_CONNECTION=sync` and SMS is off), error monitoring service, log shipping, disk alerts, WAF/fail2ban, a tested restore on the production hosting itself.

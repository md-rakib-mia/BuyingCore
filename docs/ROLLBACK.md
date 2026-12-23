# Rollback

Principle: **take a backup before every upgrade and never run `migrate:fresh`, `migrate:reset` or `db:wipe` on production.** Rollback means going back to the previous code and, if the upgrade changed the database, restoring the backup taken just before it.

## Before an upgrade
1. `php artisan buyingcore:backup` (note the file name). Copy `.env` and keep the previous release folder or zip.
2. Put the site in maintenance mode: `php artisan down`.

## If the upgrade fails before any user data changed
1. Put the previous code back (previous folder or zip), keep the same `.env`.
2. `php artisan config:clear && php artisan route:clear && php artisan view:clear`, then `php artisan up`.
3. If migrations had run: most migrations are additive (new tables or columns); the old code ignores them, so the old code normally works with the new schema. Only if it does not, use step 4.

## If data may have changed, or the old code cannot work with the new schema
1. Keep the failed state for analysis: dump the current database to a separate file.
2. Restore the pre-upgrade backup into the database (procedure and the restore-check command: `BACKUP_RESTORE.md`, `BACKUP_RECOVERY.md`). Anything entered after the backup is lost; list it from the audit log beforehand and re-enter it.
3. Put the previous code back, clear caches, `php artisan up`, run `buyingcore:doctor`.

## Migration rollback
`php artisan migrate:rollback --step=1` works for the migrations of this project (each has a `down()`), but dropping columns loses their data. Prefer restoring the backup. Rollback was exercised on MariaDB for the migrations that existed in earlier phases; **it was not run for the newest migrations (2026_10_24 to 2026_10_27) on MySQL 8**: test on staging first.

## After any rollback
Record what happened, what was lost and why, in the incident log (`SECURITY_OPERATIONS.md`).

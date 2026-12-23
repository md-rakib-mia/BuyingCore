<?php

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled housekeeping. Needs ONE cron entry on the server:
|   * * * * * cd /path/to/buyingcore && php artisan schedule:run >> /dev/null 2>&1
| See docs/DEPLOYMENT_CPANEL.md and docs/DEPLOYMENT_VPS.md.
*/
Schedule::command('buyingcore:ensure-sequences')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('buyingcore:purge-otp')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('buyingcore:purge-unverified')->weeklyOn(0, '02:30')->withoutOverlapping();
Schedule::command('buyingcore:reconcile-online-payments')->everyTenMinutes()->withoutOverlapping(15);
Schedule::command('buyingcore:reconcile-invoices')->dailyAt('01:00')->withoutOverlapping();

// Database backup every night, and a real restore test every Sunday. A failure emails BACKUP_ALERT_EMAIL.
Schedule::command('buyingcore:backup')->dailyAt('03:15')->withoutOverlapping(120);
Schedule::command('buyingcore:backup:verify')->weeklyOn(0, '04:15')->withoutOverlapping(120);

// Daily Time & Action digest to the people responsible for overdue or due-soon milestones.
Schedule::command('buyingcore:ta-alerts')->dailyAt('08:00')->withoutOverlapping(60);

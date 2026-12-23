<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class PurgeUnverifiedCommand extends Command
{
    protected $signature = 'buyingcore:purge-unverified {--days=7 : Age in days after which an unverified registration is removed}';

    protected $description = 'Remove customer registrations that never verified their email (frees the email and username)';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));

        // Only never-verified customers without any order; nothing that has business records is touched.
        $count = 0;

        User::withTrashed()->customers()->whereNull('email_verified_at')
            ->where('created_at', '<', now()->subDays($days))
            ->whereDoesntHave('orders')->whereDoesntHave('invoices')->whereDoesntHave('messages')
            ->chunkById(200, function ($users) use (&$count) {
                foreach ($users as $user) {
                    $user->forceDelete();
                    $count++;
                }
            });

        $this->info("Removed {$count} unverified registration(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}

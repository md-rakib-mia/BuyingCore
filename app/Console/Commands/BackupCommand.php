<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Throwable;

class BackupCommand extends Command
{
    protected $signature = 'buyingcore:backup {--no-prune : Keep old backups even past BACKUP_KEEP_DAYS}';

    protected $description = 'Write a compressed, checksummed backup of the database to storage/app/backups';

    public function handle(BackupService $backups): int
    {
        try {
            $result = $backups->create();
        } catch (Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());
            $backups->alert('Database backup', $e->getMessage());

            return self::FAILURE;
        }

        $this->info('Backup written: '.$result['name'].' ('.number_format($result['bytes']).' bytes, sha256 '.substr($result['sha256'], 0, 12).'…)');
        $this->line($result['copied_to'] ? 'Copied to disk: '.$result['copied_to'] : 'No second copy configured (BACKUP_COPY_DISK). Copy the file off this server yourself.');

        if (! $this->option('no-prune')) {
            $removed = $backups->prune();
            $removed > 0 && $this->line("Removed {$removed} old backup(s).");
        }

        return self::SUCCESS;
    }
}

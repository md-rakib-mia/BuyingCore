<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupVerifyCommand extends Command
{
    protected $signature = 'buyingcore:backup:verify {file? : Backup file (default: the newest one)} {--counts : Also print row counts per table}';

    protected $description = 'Restore a backup into a scratch database and check it. A backup you never restored is only a hope.';

    public function handle(BackupService $backups): int
    {
        $result = $backups->verify($this->argument('file'));

        $this->table(['Check', 'Result', 'Detail'], array_map(fn ($c) => [$c[0], $c[1] ? 'OK' : 'FAIL', $c[2]], $result['checks']));

        if ($this->option('counts') && $result['counts'] !== []) {
            $this->table(['Table', 'Rows in backup'], collect($result['counts'])->map(fn ($n, $t) => [$t, $n])->values()->all());
        }

        if ($result['ok']) {
            $this->info('The backup restored cleanly.');

            return self::SUCCESS;
        }

        $this->error('The backup did NOT pass. Do not rely on it.');
        $backups->alert('Backup restore check', collect($result['checks'])->where(1, false)->pluck(2)->implode('; '));

        return self::FAILURE;
    }
}

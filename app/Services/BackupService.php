<?php

namespace App\Services;

use App\Mail\BackupFailedMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Database backups and a real restore check.
 *
 * MySQL/MariaDB: streams mysqldump into a gzip file (never held in memory). SQLite: VACUUM INTO.
 * The database password is passed through a temporary 0600 option file, never on the command line,
 * so it cannot appear in the process list.
 *
 * "Verified" in this class means a restore was actually executed into a scratch database and the
 * table set compared with the live one. A file that merely exists is not called a backup that works.
 */
class BackupService
{
    public function directory(): string
    {
        $dir = (string) (config('buyingcore.backup.directory') ?: storage_path('app/backups'));

        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException('Cannot create the backup folder: '.$dir);
        }

        // Defence in depth for hosts that serve the storage folder by mistake.
        $guard = $dir.'/.htaccess';
        if (! is_file($guard)) {
            @file_put_contents($guard, "Require all denied\nDeny from all\n");
        }

        return $dir;
    }

    public function driver(): string
    {
        $driver = (string) DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb', 'sqlite'], true)) {
            throw new RuntimeException("Backups are not supported for the \"{$driver}\" database driver.");
        }

        return $driver === 'mariadb' ? 'mysql' : $driver;
    }

    /**
     * @return array{path:string,name:string,bytes:int,sha256:string,driver:string,copied_to:?string}
     */
    public function create(): array
    {
        $driver = $this->driver();
        $name = 'buyingcore-'.now()->format('Ymd-His').($driver === 'sqlite' ? '.sqlite.gz' : '.sql.gz');
        $final = $this->directory().'/'.$name;
        $partial = $final.'.part';

        try {
            $driver === 'sqlite' ? $this->dumpSqlite($partial) : $this->dumpMysql($partial);

            if (! is_file($partial) || filesize($partial) < 20) {
                throw new RuntimeException('The backup file is empty.');
            }

            $this->assertGzipIntact($partial);
            @chmod($partial, 0600);

            if (! rename($partial, $final)) {
                throw new RuntimeException('Could not move the finished backup into place.');
            }
        } catch (Throwable $e) {
            @unlink($partial);

            throw $e;
        }

        $sha = hash_file('sha256', $final);
        file_put_contents($final.'.sha256', $sha.'  '.$name."\n");
        @chmod($final.'.sha256', 0600);

        return [
            'path' => $final,
            'name' => $name,
            'bytes' => (int) filesize($final),
            'sha256' => $sha,
            'driver' => $driver,
            'copied_to' => $this->copyOffsite($final),
        ];
    }

    /** Newest first. @return list<array{path:string,name:string,bytes:int,modified:int}> */
    public function list(): array
    {
        $files = [];

        foreach (glob($this->directory().'/buyingcore-*.gz') ?: [] as $path) {
            $files[] = ['path' => $path, 'name' => basename($path), 'bytes' => (int) filesize($path), 'modified' => (int) filemtime($path)];
        }

        usort($files, fn ($a, $b) => [$b['modified'], $b['name']] <=> [$a['modified'], $a['name']]);

        return $files;
    }

    public function latest(): ?array
    {
        return $this->list()[0] ?? null;
    }

    /** Deletes backups older than keep_days, but always keeps the newest keep_min files. */
    public function prune(): int
    {
        $keepDays = max(1, (int) config('buyingcore.backup.keep_days'));
        $keepMin = max(1, (int) config('buyingcore.backup.keep_min'));
        $cutoff = now()->subDays($keepDays)->getTimestamp();
        $deleted = 0;

        foreach (array_slice($this->list(), $keepMin) as $file) {
            if ($file['modified'] < $cutoff) {
                @unlink($file['path']);
                @unlink($file['path'].'.sha256');
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Restores a backup into a scratch database and compares it with the live schema.
     *
     * @return array{ok:bool,checks:list<array{0:string,1:bool,2:string}>,counts:array<string,int>}
     */
    public function verify(?string $path = null): array
    {
        $path ??= $this->latest()['path'] ?? null;
        $checks = [];

        if ($path === null || ! is_file($path)) {
            return ['ok' => false, 'checks' => [['Backup file found', false, 'no backup exists yet: run php artisan buyingcore:backup']], 'counts' => []];
        }

        $checks[] = ['Backup file found', true, basename($path).' ('.number_format((int) filesize($path)).' bytes)'];

        $sidecar = $path.'.sha256';
        if (is_file($sidecar)) {
            $expected = strtok((string) file_get_contents($sidecar), ' ');
            $actual = hash_file('sha256', $path);
            $checks[] = ['Checksum matches', hash_equals((string) $expected, $actual), hash_equals((string) $expected, $actual) ? 'sha256 identical to the one recorded at backup time' : 'the file changed after it was written: it is damaged or tampered with'];
        } else {
            $checks[] = ['Checksum matches', false, 'no .sha256 file next to the backup'];
        }

        try {
            $this->assertGzipIntact($path);
            $checks[] = ['Archive readable', true, 'gzip stream is complete'];
        } catch (Throwable $e) {
            $checks[] = ['Archive readable', false, $e->getMessage()];

            return ['ok' => false, 'checks' => $checks, 'counts' => []];
        }

        try {
            $counts = str_ends_with($path, '.sqlite.gz') ? $this->restoreSqlite($path, $checks) : $this->restoreMysql($path, $checks);
        } catch (Throwable $e) {
            $checks[] = ['Restore executed', false, $e->getMessage()];

            return ['ok' => false, 'checks' => $checks, 'counts' => []];
        }

        $ok = collect($checks)->every(fn ($c) => $c[1]);

        return ['ok' => $ok, 'checks' => $checks, 'counts' => $counts];
    }

    /** Email (if configured) and log. Mail problems must never hide the original failure. */
    public function alert(string $what, string $reason): void
    {
        Log::error("{$what} failed: {$reason}");

        $to = (string) config('buyingcore.backup.alert_email');
        if ($to === '') {
            return;
        }

        try {
            Mail::to($to)->send(new BackupFailedMail($what, $reason));
        } catch (Throwable $e) {
            Log::error('Could not send the backup alert email: '.$e->getMessage());
        }
    }

    // ---------------------------------------------------------------- dumps

    private function dumpSqlite(string $target): void
    {
        $tmp = $target.'.raw';

        try {
            DB::connection()->getPdo()->exec('VACUUM INTO '.DB::connection()->getPdo()->quote($tmp));
            $this->gzipFile($tmp, $target);
        } finally {
            @unlink($tmp);
        }
    }

    private function dumpMysql(string $target): void
    {
        $cfg = DB::connection()->getConfig();
        $binary = $this->binary('dump_binary', ['mysqldump', 'mariadb-dump']);
        $option = $this->optionFile($cfg);

        try {
            $args = [$binary, '--defaults-extra-file='.$option, '--single-transaction', '--quick', '--routines', '--triggers', '--events', '--default-character-set=utf8mb4'];

            if ($this->supports($binary, '--no-tablespaces')) {
                $args[] = '--no-tablespaces';
            }

            $args[] = (string) $cfg['database'];

            $process = new Process($args, null, null, null, (float) config('buyingcore.backup.timeout_seconds'));
            $gz = gzopen($target, 'wb6');
            if ($gz === false) {
                throw new RuntimeException('Cannot write the backup file.');
            }

            $stderr = '';
            $bytes = 0;

            try {
                $process->start();
                // Default iteration drops output once read, so memory stays flat for big databases.
                foreach ($process as $type => $chunk) {
                    if ($type === Process::OUT) {
                        gzwrite($gz, $chunk);
                        $bytes += strlen($chunk);
                    } else {
                        $stderr .= $chunk;
                    }
                }
                $process->wait();
            } finally {
                gzclose($gz);
            }

            if (! $process->isSuccessful()) {
                throw new RuntimeException('mysqldump failed: '.$this->clean($stderr ?: $process->getErrorOutput()));
            }

            if ($bytes < 100) {
                throw new RuntimeException('mysqldump produced no data.');
            }
        } finally {
            @unlink($option);
        }
    }

    // -------------------------------------------------------------- restores

    /** @return array<string,int> */
    private function restoreMysql(string $path, array &$checks): array
    {
        $cfg = DB::connection()->getConfig();
        $scratch = substr((string) $cfg['database'], 0, 50).'_restore_check';
        $client = $this->binary('mysql_binary', ['mysql', 'mariadb']);
        $admin = DB::connection()->getPdo();
        $quoted = '`'.str_replace('`', '', $scratch).'`';

        $liveTables = $this->tablesOf(DB::connection());

        try {
            $admin->exec("DROP DATABASE IF EXISTS {$quoted}");
            $admin->exec("CREATE DATABASE {$quoted} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (Throwable $e) {
            throw new RuntimeException('Cannot create the scratch database "'.$scratch.'". Grant CREATE/DROP on `'.$scratch.'`.* to the database user, or restore by hand using docs/BACKUP_RESTORE.md. ('.$this->clean($e->getMessage()).')');
        }

        $option = $this->optionFile($cfg);

        try {
            $input = fopen('compress.zlib://'.$path, 'rb');
            if ($input === false) {
                throw new RuntimeException('Cannot open the backup for reading.');
            }

            $process = new Process([$client, '--defaults-extra-file='.$option, '--default-character-set=utf8mb4', $scratch], null, null, $input, (float) config('buyingcore.backup.timeout_seconds'));
            $process->run();
            fclose($input);

            if (! $process->isSuccessful()) {
                throw new RuntimeException('Importing the dump failed: '.$this->clean($process->getErrorOutput()));
            }

            $checks[] = ['Restore executed', true, "imported into scratch database {$scratch}"];

            config(['database.connections.restore_check' => array_merge($cfg, ['database' => $scratch])]);
            DB::purge('restore_check');
            $restored = DB::connection('restore_check');

            return $this->compareTables($liveTables, $restored, $checks);
        } finally {
            @unlink($option);
            DB::purge('restore_check');

            try {
                $admin->exec("DROP DATABASE IF EXISTS {$quoted}");
            } catch (Throwable) {
                // Leaving a scratch database behind is harmless and is dropped on the next run.
            }
        }
    }

    /** @return array<string,int> */
    private function restoreSqlite(string $path, array &$checks): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bcrestore');

        try {
            $this->gunzipFile($path, $tmp);
            $checks[] = ['Restore executed', true, 'unpacked into a temporary SQLite file'];

            config(['database.connections.restore_check' => ['driver' => 'sqlite', 'database' => $tmp, 'prefix' => '', 'foreign_key_constraints' => false]]);
            DB::purge('restore_check');
            $restored = DB::connection('restore_check');

            $integrity = $restored->selectOne('PRAGMA integrity_check');
            $result = (string) (((array) $integrity)['integrity_check'] ?? '');
            $checks[] = ['Database integrity check', $result === 'ok', $result === 'ok' ? 'PRAGMA integrity_check = ok' : $result];

            return $this->compareTables($this->tablesOf(DB::connection()), $restored, $checks);
        } finally {
            DB::purge('restore_check');
            @unlink($tmp);
        }
    }

    /**
     * @param  list<string>  $liveTables
     * @return array<string,int>
     */
    private function compareTables(array $liveTables, $restored, array &$checks): array
    {
        $restoredTables = $this->tablesOf($restored);
        $missing = array_values(array_diff($liveTables, $restoredTables));

        $checks[] = ['Every live table is in the backup', $missing === [], $missing === [] ? count($liveTables).' tables, all present' : 'missing: '.implode(', ', $missing)];

        $counts = [];
        foreach ($restoredTables as $table) {
            $counts[$table] = (int) $restored->table($table)->count();
        }

        // Counts are reported, not compared: the live database keeps changing after the dump was taken.
        $hasUsers = ($counts['users'] ?? 0) > 0;
        $liveUsers = (int) DB::table('users')->count();
        $checks[] = ['Restored data is not empty', $liveUsers === 0 || $hasUsers, 'users in backup: '.($counts['users'] ?? 0)];

        return $counts;
    }

    /** @return list<string> */
    private function tablesOf($connection): array
    {
        // On MySQL, getTables() without a schema lists EVERY database on the server, which would make
        // the comparison meaningless. Always restrict it to this connection's own database.
        $schema = $connection->getDriverName() === 'sqlite' ? null : $connection->getDatabaseName();
        $names = array_map(fn ($t) => is_array($t) ? $t['name'] : $t->name, $connection->getSchemaBuilder()->getTables($schema));
        sort($names);

        return array_values(array_filter($names, fn ($n) => ! str_starts_with($n, 'sqlite_')));
    }

    // ----------------------------------------------------------------- utils

    private function copyOffsite(string $file): ?string
    {
        $disk = (string) config('buyingcore.backup.copy_disk');
        if ($disk === '') {
            return null;
        }

        $stream = fopen($file, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Cannot read the backup to copy it.');
        }

        try {
            $remote = 'buyingcore-backups/'.basename($file);
            if (! Storage::disk($disk)->writeStream($remote, $stream)) {
                throw new RuntimeException("Copying to disk \"{$disk}\" failed.");
            }
            Storage::disk($disk)->put($remote.'.sha256', (string) file_get_contents($file.'.sha256'));

            // Read back what the disk now holds: a copy that is missing or the wrong size is a failed backup, not a silent one.
            $expected = filesize($file);
            $actual = Storage::disk($disk)->size($remote);
            if ($expected === false || $actual !== $expected) {
                throw new RuntimeException("The copy on disk \"{$disk}\" is {$actual} bytes but the backup is {$expected}.");
            }
        } finally {
            fclose($stream);
        }

        return $disk;
    }

    private function binary(string $configKey, array $candidates): string
    {
        $configured = (string) config('buyingcore.backup.'.$configKey);
        if ($configured !== '') {
            return $configured;
        }

        foreach ($candidates as $candidate) {
            $probe = new Process([$candidate, '--version']);
            $probe->run();
            if ($probe->isSuccessful()) {
                return $candidate;
            }
        }

        throw new RuntimeException('Cannot find '.$candidates[0].' on this server. Install the MySQL client tools or set BACKUP_'.strtoupper(str_replace('_binary', '', $configKey)).'_BINARY in .env.');
    }

    private function supports(string $binary, string $flag): bool
    {
        $help = new Process([$binary, '--help']);
        $help->run();

        return str_contains($help->getOutput().$help->getErrorOutput(), $flag);
    }

    /** Writes credentials to a private temp file so they never appear in the process list. */
    private function optionFile(array $cfg): string
    {
        $file = tempnam(sys_get_temp_dir(), 'bcopt');
        chmod($file, 0600);

        $esc = fn (string $v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $v).'"';
        $lines = ['[client]', 'user='.$esc((string) ($cfg['username'] ?? ''))];

        if (($cfg['password'] ?? '') !== '') {
            $lines[] = 'password='.$esc((string) $cfg['password']);
        }

        if (! empty($cfg['unix_socket'])) {
            $lines[] = 'socket='.$esc((string) $cfg['unix_socket']);
        } else {
            $lines[] = 'host='.$esc((string) ($cfg['host'] ?? '127.0.0.1'));
            $lines[] = 'port='.(int) ($cfg['port'] ?? 3306);
        }

        file_put_contents($file, implode("\n", $lines)."\n");

        return $file;
    }

    private function gzipFile(string $from, string $to): void
    {
        $in = fopen($from, 'rb');
        $out = gzopen($to, 'wb6');
        if ($in === false || $out === false) {
            throw new RuntimeException('Cannot compress the backup.');
        }

        while (! feof($in)) {
            gzwrite($out, (string) fread($in, 1 << 20));
        }

        fclose($in);
        gzclose($out);
    }

    private function gunzipFile(string $from, string $to): void
    {
        $in = gzopen($from, 'rb');
        $out = fopen($to, 'wb');
        if ($in === false || $out === false) {
            throw new RuntimeException('Cannot unpack the backup.');
        }

        while (! gzeof($in)) {
            fwrite($out, (string) gzread($in, 1 << 20));
        }

        gzclose($in);
        fclose($out);
    }

    /**
     * Inflates the whole stream and requires its end marker, so a truncated file or a bad CRC is
     * caught. (gzread() alone silently returns whatever it could read from a cut-off file.)
     */
    private function assertGzipIntact(string $path): void
    {
        $in = @fopen($path, 'rb');
        $context = @inflate_init(ZLIB_ENCODING_GZIP);
        if ($in === false || $context === false) {
            throw new RuntimeException('The backup is not a valid gzip file.');
        }

        $total = 0;

        try {
            while (! feof($in)) {
                $chunk = fread($in, 1 << 20);
                if ($chunk === '' || $chunk === false) {
                    break;
                }
                $out = @inflate_add($context, $chunk);
                if ($out === false) {
                    throw new RuntimeException('The backup archive is corrupt.');
                }
                $total += strlen($out);
            }
        } catch (\ValueError|\ErrorException) {
            throw new RuntimeException('The backup archive is corrupt.');
        } finally {
            fclose($in);
        }

        if (inflate_get_status($context) !== ZLIB_STREAM_END) {
            throw new RuntimeException('The backup archive is cut short (the end of the file is missing).');
        }

        if ($total === 0) {
            throw new RuntimeException('The backup archive contains no data.');
        }
    }

    /** Keeps error text short and removes anything that looks like a password argument. */
    private function clean(string $text): string
    {
        return mb_substr(trim(preg_replace('/(password[=\s]+)\S+/i', '$1***', $text) ?? $text), 0, 400);
    }
}

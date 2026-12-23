<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Read-only health check. Every line is something this command actually inspected. */
class DoctorCommand extends Command
{
    protected $signature = 'buyingcore:doctor';

    protected $description = 'Check PHP, configuration, folders, database and optional services';

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    public function handle(): int
    {
        $prod = app()->environment('production');

        $this->check('PHP version', version_compare(PHP_VERSION, '8.2.0', '>=') ? 'OK' : 'FAIL', PHP_VERSION.' (needs 8.2 or newer)');

        foreach (['mbstring', 'openssl', 'fileinfo', 'ctype', 'json', 'tokenizer', 'xml', 'curl', 'dom', 'gd'] as $ext) {
            $required = $ext !== 'gd';
            $this->check("PHP extension: {$ext}", extension_loaded($ext) ? 'OK' : ($required ? 'FAIL' : 'WARN'), extension_loaded($ext) ? 'loaded' : ($required ? 'missing: enable it in your PHP settings' : 'missing: PDF images and image checks may not work'));
        }

        $driver = config('database.default');
        $pdo = $driver === 'sqlite' ? 'pdo_sqlite' : 'pdo_mysql';
        $this->check("PHP extension: {$pdo}", extension_loaded($pdo) ? 'OK' : 'FAIL', extension_loaded($pdo) ? 'loaded' : 'missing');

        $this->check('APP_KEY', filled(config('app.key')) ? 'OK' : 'FAIL', filled(config('app.key')) ? 'set' : 'empty: run php artisan buyingcore:install');

        $blind = (string) config('buyingcore.blind_index_key');
        $this->check('BLIND_INDEX_KEY', $blind !== '' && $blind !== (string) config('app.key') ? 'OK' : 'FAIL', $blind === '' ? 'empty' : ($blind === (string) config('app.key') ? 'must differ from APP_KEY' : 'set'));

        $this->check('APP_DEBUG', $prod && config('app.debug') ? 'FAIL' : 'OK', $prod && config('app.debug') ? 'must be false in production' : 'ok for this environment');
        $this->check('APP_URL', $prod && ! str_starts_with((string) config('app.url'), 'https://') ? 'WARN' : 'OK', (string) config('app.url'));
        $this->check('Secure cookies', $prod && ! config('session.secure') ? 'WARN' : 'OK', $prod ? 'SESSION_SECURE_COOKIE='.(config('session.secure') ? 'true' : 'false') : 'not enforced outside production');

        foreach ([storage_path(), storage_path('framework'), storage_path('logs'), base_path('bootstrap/cache')] as $dir) {
            $this->check('Writable: '.str_replace(base_path().'/', '', $dir), is_dir($dir) && is_writable($dir) ? 'OK' : 'FAIL', is_dir($dir) ? (is_writable($dir) ? 'writable' : 'not writable by the web user') : 'missing');
        }

        $this->check('public/storage link', is_link(public_path('storage')) || is_dir(public_path('storage')) ? 'OK' : 'WARN', 'product images need it (php artisan storage:link)');

        try {
            DB::connection()->getPdo();
            $this->check('Database connection', 'OK', "connection \"{$driver}\"");
            $this->check('Database schema', Schema::hasTable('users') && Schema::hasTable('orders') ? 'OK' : 'FAIL', Schema::hasTable('users') ? 'tables present' : 'run php artisan buyingcore:install');

            if (Schema::hasTable('users')) {
                $this->check('Owner Admin account', User::query()->where('role', User::ROLE_OWNER_ADMIN)->exists() ? 'OK' : 'WARN', 'at least one is needed to sign in to /admin');
            }
        } catch (Throwable $e) {
            $this->check('Database connection', 'FAIL', $e::class);
        }

        $mailer = (string) config('mail.default');
        $smtpOk = $mailer !== 'smtp' || filled(config('mail.mailers.smtp.host'));
        $tfRequired = (bool) config('buyingcore.two_factor.required');
        $this->check('Two-factor sign-in', $prod && ! $tfRequired ? 'WARN' : 'OK', $tfRequired ? 'required for Staff, Admin and Owner Admin (REQUIRE_2FA=true)' : 'REQUIRE_2FA is off'.($prod ? ': turn it on for production' : ' (fine for development)'));

        $this->check('Mail', ! $smtpOk ? 'WARN' : (in_array($mailer, ['log', 'array'], true) ? 'WARN' : 'OK'), $mailer === 'smtp' ? ($smtpOk ? 'SMTP host set (send a test: php artisan buyingcore:test-mail you@example.com)' : 'MAIL_HOST is empty: OTP and order emails cannot be sent') : "MAIL_MAILER={$mailer} does not send real email");

        $this->check('Queue', 'INFO', 'QUEUE_CONNECTION='.config('queue.default').(config('queue.default') === 'sync' ? ' (mail is sent inside the web request; no worker needed)' : ' (a queue worker must be running)'));
        $this->check('Google Maps', 'INFO', filled(config('buyingcore.maps.api_key')) ? 'key set (restrict it by HTTP referrer)' : 'no key: tracking shows status only');
        $this->check('AI assistant', 'INFO', ! config('assistant.enabled') ? 'disabled' : (filled(config('assistant.'.config('assistant.provider').'.api_key')) && filled(config('assistant.'.config('assistant.provider').'.model')) ? 'enabled, provider '.config('assistant.provider') : 'enabled but key/model missing: keyword fallback only'));
        $this->backupCheck($prod);
        $this->check('Scheduler', 'INFO', 'needs one cron entry running "php artisan schedule:run" every minute (cannot be verified from here)');

        $this->table(['Check', 'Result', 'Detail'], $this->rows);

        $failures = collect($this->rows)->where(1, 'FAIL')->count();
        $failures === 0 ? $this->info('No blocking problems found.') : $this->error("{$failures} blocking problem(s) found.");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function gatewayCheck(bool $prod): void
    {
        $registry = app(\App\Services\Gateways\GatewayRegistry::class);
        $active = $registry->active();

        if (! $active->enabled()) {
            $this->check('Online payment', 'INFO', 'off (credentials of "'.$active->key().'" are empty; PAYMENT_GATEWAY='.config('gateway.default').')');
        } elseif ($active->isSandbox()) {
            $this->check('Online payment', $prod ? 'WARN' : 'INFO', $active->label().' is in SANDBOX mode'.($prod ? ': "Pay online" is hidden on a production site until its SANDBOX setting is false' : ''));
        } else {
            $this->check('Online payment', 'OK', $active->label().' live mode; make sure the IPN address is set with the provider (docs/INTEGRATIONS.md)');
        }

        foreach ($registry::keys() as $key) {
            $g = $registry->for($key);
            if ($g->key() !== $active->key() && $g->enabled()) {
                $this->check('Online payment ('.$g->label().')', 'INFO', 'configured but not the active gateway: only callbacks of earlier attempts are processed');
            }
        }
    }

    private function offsiteCheck(): void
    {
        $disk = (string) config('buyingcore.backup.copy_disk');

        if ($disk === '') {
            $this->check('Off-site backup copy', 'INFO', 'not set (BACKUP_COPY_DISK is empty): backups stay on this server only');

            return;
        }

        $cfg = config("filesystems.disks.{$disk}");

        if (! is_array($cfg)) {
            $this->check('Off-site backup copy', 'WARN', "BACKUP_COPY_DISK names \"{$disk}\" but no such disk is defined in config/filesystems.php");
        } elseif (($cfg['driver'] ?? '') === 's3' && ! class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class)) {
            $this->check('Off-site backup copy', 'WARN', 'the s3 driver is missing: run composer require league/flysystem-aws-s3-v3 "^3.0"');
        } elseif (($cfg['driver'] ?? '') === 's3' && (blank($cfg['bucket'] ?? null) || blank($cfg['key'] ?? null) || blank($cfg['secret'] ?? null))) {
            $this->check('Off-site backup copy', 'WARN', 'AWS_BUCKET, AWS_ACCESS_KEY_ID or AWS_SECRET_ACCESS_KEY is empty');
        } else {
            $this->check('Off-site backup copy', 'OK', "configured on disk \"{$disk}\" (each backup is read back and its size compared); this check does not contact the service");
        }
    }

    private function backupCheck(bool $prod): void
    {
        $this->offsiteCheck();
        $this->gatewayCheck($prod);

        try {
            $latest = app(\App\Services\BackupService::class)->latest();
        } catch (\Throwable $e) {
            $this->check('Database backup', $prod ? 'WARN' : 'INFO', 'cannot inspect the backup folder: '.$e->getMessage());

            return;
        }

        if ($latest === null) {
            $this->check('Database backup', $prod ? 'WARN' : 'INFO', 'no backup yet: run php artisan buyingcore:backup (the scheduler also does this nightly)');

            return;
        }

        $hours = (int) floor((time() - $latest['modified']) / 3600);
        $max = (int) config('buyingcore.backup.max_age_hours');
        $stale = $hours > $max;
        $this->check('Database backup', $stale ? 'WARN' : 'OK', 'newest is '.$hours.' hour(s) old'.($stale ? " (over {$max}): is the scheduler cron running?" : '').'; run buyingcore:backup:verify to prove it restores');
    }

    private function check(string $name, string $result, string $detail): void
    {
        $this->rows[] = [$name, $result, $detail];
    }
}

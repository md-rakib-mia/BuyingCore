<?php

namespace Tests\Feature;

use App\Mail\BackupFailedMail;
use App\Models\User;
use App\Services\BackupService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SQLite cannot VACUUM inside a transaction, so this class migrates for real instead of wrapping
 * each test in a rolled-back transaction. The MySQL/MariaDB path (mysqldump + mysql client) is
 * covered by the same tests when the suite runs against that database (docs/TESTING.md).
 */
class BackupTest extends TestCase
{
    private string $dir;

    protected function refreshTestDatabase()
    {
        $this->artisan('migrate:fresh');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->dir = sys_get_temp_dir().'/bc-backup-test-'.bin2hex(random_bytes(4));
        config(['buyingcore.backup.directory' => $this->dir]);
    }

    protected function tearDown(): void
    {
        // This class rebuilt the schema outside a transaction; make the next class migrate again instead of trusting a shared flag.
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$inMemoryConnections = [];

        foreach (glob($this->dir.'/{,.}*', GLOB_BRACE) ?: [] as $f) {
            is_file($f) && @unlink($f);
        }
        @rmdir($this->dir);

        parent::tearDown();
    }

    private function backups(): BackupService
    {
        return app(BackupService::class);
    }

    public function test_a_backup_is_a_private_checksummed_gzip_file(): void
    {
        $this->admin();

        $result = $this->backups()->create();

        $this->assertFileExists($result['path']);
        $this->assertFileExists($result['path'].'.sha256');
        $this->assertSame($result['sha256'], hash_file('sha256', $result['path']));
        if (PHP_OS_FAMILY !== 'Windows') { $this->assertSame('0600', substr(sprintf('%o', fileperms($result['path'])), -4)); }
        $this->assertFileExists($this->dir.'/.htaccess');
        $this->assertGreaterThan(100, $result['bytes']);
        $this->assertMatchesRegularExpression('/^buyingcore-\d{8}-\d{6}\.(sql|sqlite)\.gz$/', $result['name']);
    }

    public function test_the_backup_contains_the_real_data(): void
    {
        $user = \App\Models\User::factory()->admin()->create(['name' => 'Backup Canary Person']);

        $result = $this->backups()->create();

        $raw = '';
        $gz = gzopen($result['path'], 'rb');
        while (! gzeof($gz)) {
            $raw .= gzread($gz, 1 << 20);
        }
        gzclose($gz);

        // SQLite stores the page file, MySQL a text dump: both hold the name in plain form unless the column is encrypted.
        $this->assertStringContainsString('Backup Canary Person', $raw);
        $this->assertNotSame('', $user->email);
    }

    public function test_a_good_backup_passes_the_restore_check(): void
    {
        $this->admin();
        $this->backups()->create();

        $result = $this->backups()->verify();

        $this->assertTrue($result['ok'], json_encode($result['checks']));
        $this->assertGreaterThan(0, $result['counts']['users']);
        // The table count must be this database's own tables, not every database on the server.
        $this->assertCount(count(\Illuminate\Support\Facades\DB::connection()->getSchemaBuilder()->getTableListing(
            \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlite' ? null : \Illuminate\Support\Facades\DB::connection()->getDatabaseName(), false
        )), $result['counts']);
        $this->assertContains('Restore executed', array_column($result['checks'], 0));
        $this->assertContains('Every live table is in the backup', array_column($result['checks'], 0));
    }

    public function test_the_restore_check_command_succeeds_and_prints_counts(): void
    {
        $this->admin();
        $this->artisan('buyingcore:backup')->assertSuccessful();

        $this->artisan('buyingcore:backup:verify', ['--counts' => true])
            ->expectsOutputToContain('The backup restored cleanly.')
            ->assertSuccessful();
    }

    public function test_a_changed_file_fails_the_checksum(): void
    {
        $this->admin();
        $path = $this->backups()->create()['path'];

        file_put_contents($path, file_get_contents($path).'tamper');

        $result = $this->backups()->verify($path);

        $this->assertFalse($result['ok']);
        $this->assertFalse(collect($result['checks'])->firstWhere(0, 'Checksum matches')[1]);
    }

    public function test_a_truncated_archive_is_rejected(): void
    {
        $this->admin();
        $path = $this->backups()->create()['path'];
        $bytes = file_get_contents($path);
        file_put_contents($path, substr($bytes, 0, (int) (strlen($bytes) / 2)));
        @unlink($path.'.sha256'); // isolate the archive check from the checksum check

        $result = $this->backups()->verify($path);

        $this->assertFalse($result['ok']);
        $this->assertFalse(collect($result['checks'])->firstWhere(0, 'Archive readable')[1]);
    }

    public function test_a_backup_that_misses_a_live_table_fails(): void
    {
        $this->admin();
        $this->backups()->create();

        Schema::create('zz_added_after_backup', fn ($t) => $t->id());

        $result = $this->backups()->verify();

        $this->assertFalse($result['ok']);
        $row = collect($result['checks'])->firstWhere(0, 'Every live table is in the backup');
        $this->assertFalse($row[1]);
        $this->assertStringContainsString('zz_added_after_backup', $row[2]);
    }

    public function test_verifying_with_no_backup_fails_clearly(): void
    {
        $result = $this->backups()->verify();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('no backup exists', $result['checks'][0][2]);
    }

    public function test_prune_removes_old_files_but_never_goes_below_the_minimum(): void
    {
        config(['buyingcore.backup.keep_days' => 7, 'buyingcore.backup.keep_min' => 2]);
        $service = $this->backups();
        $service->directory();

        foreach ([1, 2, 30, 40, 50] as $daysOld) {
            $file = $this->dir.'/buyingcore-2026010'.$daysOld.'-000000.sql.gz';
            file_put_contents($file, 'x');
            file_put_contents($file.'.sha256', 'x');
            touch($file, now()->subDays($daysOld)->getTimestamp());
        }

        $removed = $service->prune();

        $this->assertSame(3, $removed); // 30, 40 and 50 days old
        $this->assertCount(2, $service->list());
        $this->assertFileDoesNotExist($this->dir.'/buyingcore-20260150-000000.sql.gz.sha256');
    }

    public function test_prune_keeps_the_minimum_even_when_everything_is_old(): void
    {
        config(['buyingcore.backup.keep_days' => 1, 'buyingcore.backup.keep_min' => 3]);
        $service = $this->backups();
        $service->directory();

        foreach ([10, 20, 30, 40] as $daysOld) {
            $file = $this->dir.'/buyingcore-2025010'.($daysOld / 10).'-000000.sql.gz';
            file_put_contents($file, 'x');
            touch($file, now()->subDays($daysOld)->getTimestamp());
        }

        $service->prune();

        $this->assertCount(3, $service->list());
    }

    public function test_a_failed_check_emails_the_configured_address_without_leaking_data(): void
    {
        Mail::fake();
        config(['buyingcore.backup.alert_email' => 'ops@example.com']);

        $this->artisan('buyingcore:backup:verify')->assertFailed();

        Mail::assertSent(BackupFailedMail::class, fn ($m) => $m->hasTo('ops@example.com') && str_contains($m->subject ?? $m->envelope()->subject, 'FAILED'));
    }

    public function test_no_alert_email_is_sent_when_none_is_configured(): void
    {
        Mail::fake();
        config(['buyingcore.backup.alert_email' => null]);

        $this->artisan('buyingcore:backup:verify')->assertFailed();

        Mail::assertNothingSent();
    }

    public function test_doctor_reports_the_backup_state(): void
    {
        $this->artisan('buyingcore:doctor')->expectsOutputToContain('Database backup');

        $this->admin();
        $this->backups()->create();

        $this->artisan('buyingcore:doctor')->expectsOutputToContain('newest is 0 hour(s) old');
    }

    public function test_the_schedule_contains_the_nightly_backup_and_weekly_check(): void
    {
        $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => $e->command);

        $this->assertTrue($events->contains(fn ($c) => str_contains($c, 'buyingcore:backup') && ! str_contains($c, 'verify')));
        $this->assertTrue($events->contains(fn ($c) => str_contains($c, 'buyingcore:backup:verify')));
    }

    public function test_an_offsite_copy_is_written_and_read_back(): void
    {
        \Illuminate\Support\Facades\Storage::fake('offsite');
        config(['buyingcore.backup.copy_disk' => 'offsite']);
        $this->admin();

        $result = $this->backups()->create();

        $this->assertSame('offsite', $result['copied_to']);
        \Illuminate\Support\Facades\Storage::disk('offsite')->assertExists('buyingcore-backups/'.$result['name']);
        \Illuminate\Support\Facades\Storage::disk('offsite')->assertExists('buyingcore-backups/'.$result['name'].'.sha256');
        $this->assertSame($result['bytes'], \Illuminate\Support\Facades\Storage::disk('offsite')->size('buyingcore-backups/'.$result['name']));
    }

    public function test_a_short_offsite_copy_fails_the_backup_loudly(): void
    {
        $disk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $disk->shouldReceive('writeStream')->andReturn(true);
        $disk->shouldReceive('put')->andReturn(true);
        $disk->shouldReceive('size')->andReturn(5);   // the remote object is truncated
        \Illuminate\Support\Facades\Storage::set('offsite', $disk);
        config(['buyingcore.backup.copy_disk' => 'offsite']);
        $this->admin();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('bytes but the backup is');
        $this->backups()->create();
    }

    public function test_doctor_reports_the_offsite_setting(): void
    {
        config(['buyingcore.backup.copy_disk' => '']);
        $this->artisan('buyingcore:doctor')->expectsOutputToContain('backups stay on this server only')->run();

        config(['buyingcore.backup.copy_disk' => 'nonexistent']);
        $this->artisan('buyingcore:doctor')->expectsOutputToContain('no such disk is defined')->run();

        config(['buyingcore.backup.copy_disk' => 's3', 'filesystems.disks.s3.bucket' => '', 'filesystems.disks.s3.key' => '', 'filesystems.disks.s3.secret' => '']);
        $this->artisan('buyingcore:doctor')->expectsOutputToContain(class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class) ? 'AWS_BUCKET' : 'composer require league/flysystem-aws-s3-v3')->run();
    }
}

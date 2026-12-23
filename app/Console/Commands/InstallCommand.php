<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One-command setup for a fresh deployment. Safe to re-run: migrations only add what is missing,
 * seeders never reset an existing Owner Admin or number counters, and nothing here is reachable
 * from the web. It reports only what it verified itself.
 */
class InstallCommand extends Command
{
    protected $signature = 'buyingcore:install
        {--no-seed : Run migrations only, skip the seeders}
        {--skip-link : Do not create the public/storage link}
        {--optimize : Cache config, routes and views at the end (production)}';

    protected $description = 'Prepare keys, database, seed data and storage link for a new BuyingCore installation';

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $results = [];

    public function handle(): int
    {
        $this->line('BuyingCore installer');

        $keys = $this->prepareKeys();

        if ($keys !== 'ok') {
            $this->table(['Step', 'Result', 'Detail'], $this->results);

            if ($keys === 'written') {
                $this->warn('Keys were written to .env. Run the same command again so the application picks them up.');
            }

            return self::FAILURE;
        }

        $failed = ! $this->checkDatabase() || ! $this->migrate() || ! $this->seedStep();

        if (! $failed) {
            $this->storageLink();
            $this->verifyData();

            if ($this->option('optimize')) {
                $this->optimize();
            }
        }

        $this->table(['Step', 'Result', 'Detail'], $this->results);

        if ($failed || collect($this->results)->contains(fn (array $r) => $r[1] === 'FAIL')) {
            $this->error('Installation is NOT complete. Fix the FAIL rows above and run the command again.');

            return self::FAILURE;
        }

        $warnings = collect($this->results)->where(1, 'WARN')->count();
        $this->info($warnings > 0 ? "Installation finished with {$warnings} warning(s). Read the WARN rows." : 'Installation finished. Run "php artisan buyingcore:doctor" for a full health check.');

        return self::SUCCESS;
    }

    /**
     * Writes APP_KEY and BLIND_INDEX_KEY into .env when they are empty.
     *
     * @return 'ok'|'written'|'fail'
     */
    private function prepareKeys(): string
    {
        $envPath = base_path('.env');

        if (! is_file($envPath)) {
            $this->record('.env file', 'FAIL', 'Copy .env.example to .env and fill in the database settings first.');

            return 'fail';
        }

        $env = (string) file_get_contents($envPath);
        $wrote = false;

        if (blank(config('app.key'))) {
            $env = $this->setEnv($env, 'APP_KEY', 'base64:'.base64_encode(random_bytes(32)));
            $this->record('APP_KEY', 'DONE', 'Generated a new application key (only done because it was empty).');
            $wrote = true;
        }

        if (blank(config('buyingcore.blind_index_key'))) {
            $env = $this->setEnv($env, 'BLIND_INDEX_KEY', bin2hex(random_bytes(32)));
            $this->record('BLIND_INDEX_KEY', 'DONE', 'Generated the phone-lookup key. Back it up: changing it later needs a re-index.');
            $wrote = true;
        }

        if ($wrote) {
            if (@file_put_contents($envPath, $env) === false) {
                $this->record('.env write', 'FAIL', '.env is not writable. Set APP_KEY and BLIND_INDEX_KEY by hand (see docs/MANUAL_SETUP.md).');

                return 'fail';
            }

            return 'written';
        }

        $this->record('Keys', 'OK', 'APP_KEY and BLIND_INDEX_KEY are set.');

        return 'ok';
    }

    private function checkDatabase(): bool
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->record('Database', 'FAIL', 'Cannot connect ('.$e::class.'). Check DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD.');

            return false;
        }

        $this->record('Database', 'OK', 'Connected using the "'.config('database.default').'" connection.');

        return true;
    }

    private function migrate(): bool
    {
        try {
            $code = Artisan::call('migrate', ['--force' => true]);
        } catch (Throwable $e) {
            $this->record('Migrations', 'FAIL', $e::class.': '.$e->getMessage());

            return false;
        }

        if ($code !== 0) {
            $this->record('Migrations', 'FAIL', trim(Artisan::output()));

            return false;
        }

        $this->record('Migrations', 'OK', 'Database schema is up to date.');

        return true;
    }

    private function seedStep(): bool
    {
        if ($this->option('no-seed')) {
            $this->record('Seed data', 'SKIP', '--no-seed given');

            return true;
        }

        try {
            $code = Artisan::call('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);
        } catch (Throwable $e) {
            $this->record('Seed data', 'FAIL', $e::class.': '.$e->getMessage());

            return false;
        }

        if ($code !== 0) {
            $this->record('Seed data', 'FAIL', trim(Artisan::output()));

            return false;
        }

        $this->record('Seed data', 'OK', 'Settings, number counters, categories and products are in place.');

        return true;
    }

    private function storageLink(): void
    {
        if ($this->option('skip-link')) {
            $this->record('Storage link', 'SKIP', '--skip-link given');

            return;
        }

        $link = public_path('storage');

        if (file_exists($link) || is_link($link)) {
            $this->record('Storage link', 'OK', 'public/storage already exists.');

            return;
        }

        try {
            Artisan::call('storage:link');
        } catch (Throwable) {
            // Verified below by checking the filesystem, not by trusting the call.
        }

        if (is_link($link) || file_exists($link)) {
            $this->record('Storage link', 'OK', 'Created public/storage.');
        } else {
            $this->record('Storage link', 'WARN', 'Could not create the link (some shared hosts block symlinks). Product images will not show until you fix it: see docs/DEPLOYMENT_CPANEL.md.');
        }
    }

    private function verifyData(): void
    {
        $owner = User::query()->where('role', User::ROLE_OWNER_ADMIN)->exists();

        $this->record(
            'Owner Admin',
            $owner ? 'OK' : 'WARN',
            $owner ? 'An Owner Admin account exists (its password is never printed).' : 'None exists. Set ADMIN_EMAIL and ADMIN_INITIAL_PASSWORD (12+ characters) in .env and run: php artisan db:seed --class=OwnerAdminSeeder --force'
        );

        $this->record('Catalog', 'INFO', Category::query()->count().' categories, '.Product::query()->count().' products.');
    }

    private function optimize(): void
    {
        try {
            Artisan::call('optimize');
            $this->record('Optimize', 'OK', 'Config, routes and views cached. After editing .env, run: php artisan config:clear');
        } catch (Throwable $e) {
            $this->record('Optimize', 'WARN', $e::class);
        }
    }

    private function record(string $step, string $result, string $detail): void
    {
        $this->results[] = [$step, $result, $detail];
    }

    private function setEnv(string $env, string $key, string $value): string
    {
        $line = "{$key}={$value}";

        if (preg_match("/^{$key}=.*$/m", $env) === 1) {
            return (string) preg_replace("/^{$key}=.*$/m", $line, $env, 1);
        }

        return rtrim($env)."\n".$line."\n";
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Production-safe bootstrap data only. Every seeder below creates records
     * that are missing and never overwrites or resets existing ones.
     * Demo data runs only when SEED_DEMO_DATA=true, and never in production.
     */
    public function run(): void
    {
        $this->call([
            SettingsSeeder::class,
            SequenceSeeder::class,
            CategorySeeder::class,
            ProductSeeder::class,
            OwnerAdminSeeder::class,
        ]);

        if (config('buyingcore.seed_demo_data')) {
            $this->call(DemoDataSeeder::class);
        }
    }
}

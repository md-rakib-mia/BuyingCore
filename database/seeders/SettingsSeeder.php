<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    /**
     * Default settings. Existing values are never overwritten, so re-running
     * the seeder cannot undo changes made on the Settings page.
     */
    public function run(): void
    {
        $defaults = [
            'company_name' => 'BuyingCore',
            'company_address' => '',
            'company_phone' => '',
            'company_email' => '',
            'invoice_footer' => 'Thank you for your business.',
            'default_moq' => (string) config('buyingcore.default_moq'),
            'invoice_due_days' => (string) config('buyingcore.invoice.default_due_days'),
        ];

        foreach ($defaults as $key => $value) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}

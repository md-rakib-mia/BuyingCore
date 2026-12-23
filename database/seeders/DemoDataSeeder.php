<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderNumberGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEVELOPMENT ONLY. Creates demo customers (known password) and two sample orders.
 * Refuses to run when APP_ENV=production. Enable with SEED_DEMO_DATA=true.
 * No demo admin or staff accounts are created: use the bootstrap Owner Admin.
 */
class DemoDataSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'DemoPass#2026';

    public function run(OrderNumberGenerator $numbers): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoDataSeeder refused to run: APP_ENV is production.');

            return;
        }

        $customers = [
            ['name' => 'Demo Customer One', 'email' => 'demo.customer1@example.test', 'username' => 'demo_customer1', 'phone' => '01712345601'],
            ['name' => 'Demo Customer Two', 'email' => 'demo.customer2@example.test', 'username' => 'demo_customer2', 'phone' => '01812345602'],
            ['name' => 'Demo Customer Three', 'email' => 'demo.customer3@example.test', 'username' => 'demo_customer3', 'phone' => '01912345603'],
        ];

        $created = [];

        foreach ($customers as $row) {
            $customer = User::withTrashed()->where('email', $row['email'])->first();

            if ($customer === null) {
                $customer = new User([
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'username' => $row['username'],
                    'phone' => $row['phone'],
                    'password' => self::DEMO_PASSWORD,
                    'terms_accepted_at' => now(),
                ]);

                $customer->forceFill([
                    'role' => User::ROLE_CUSTOMER,
                    'is_active' => true,
                    'must_change_password' => false,
                    'email_verified_at' => now(),
                ])->save();
            }

            $created[] = $customer;
        }

        $orders = [
            [
                'customer' => $created[0],
                'address' => 'House 12, Road 4, Sector 7, Uttara, Dhaka',
                'lines' => [
                    ['sku' => 'SHT-001', 'quantity' => 120, 'color' => 'White', 'sizes' => ['M' => 40, 'L' => 50, 'XL' => 30]],
                    ['sku' => 'HOD-001', 'quantity' => 100, 'color' => 'Black', 'sizes' => ['M' => 30, 'L' => 40, 'XL' => 30]],
                ],
            ],
            [
                'customer' => $created[1],
                'address' => 'Plot 8, Agrabad Commercial Area, Chattogram',
                'lines' => [
                    ['sku' => 'SHO-001', 'quantity' => 200, 'color' => 'Grey', 'sizes' => ['41' => 70, '42' => 80, '43' => 50]],
                ],
            ],
        ];

        foreach ($orders as $spec) {
            /** @var User $customer */
            $customer = $spec['customer'];

            if ($customer->orders()->exists()) {
                continue;
            }

            DB::transaction(function () use ($spec, $customer, $numbers) {
                $order = new Order([
                    'customer_id' => $customer->id,
                    'customer_name' => $customer->name,
                    'delivery_address' => $spec['address'],
                    'contact_number' => $customer->phone,
                    'requested_date' => now()->addDays(45)->toDateString(),
                    'notes' => 'Demo order (development data).',
                ]);

                $order->forceFill([
                    'order_number' => $numbers->next(),
                    'status' => Order::STATUS_PLACED,
                    'placed_at' => now(),
                ])->save();

                foreach ($spec['lines'] as $line) {
                    $product = Product::query()->where('sku', $line['sku'])->firstOrFail();

                    $order->items()->create([
                        'product_id' => $product->id,
                        'sku' => $product->sku,
                        'product_name' => $product->name,
                        'unit_price' => $product->unit_price,
                        'quantity' => $line['quantity'],
                        'color' => $line['color'],
                        'size_breakdown' => $line['sizes'],
                    ]);
                }
            });
        }

        $this->command?->info('Demo customers/orders ready. Demo password is development-only (see DemoDataSeeder::DEMO_PASSWORD).');
    }
}

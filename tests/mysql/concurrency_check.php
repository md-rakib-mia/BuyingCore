<?php

/*
 * Concurrency check for MySQL / MariaDB. NOT part of the PHPUnit suite.
 *
 * SQLite cannot show row locks working, so this script starts several PHP processes
 * at the same instant against a real database and checks the business rules afterwards:
 *
 *   A  order numbers      12 parallel orders           -> 12 unique numbers, no duplicates, no failures
 *   B  double payment     6 parallel full payments     -> exactly 1 accepted, amount_paid == total
 *   C  double reversal    5 parallel reversals         -> exactly 1 accepted, net paid == 0
 *   D  stock oversell     6 parallel orders of 100     -> exactly 1 accepted (stock 100 is reserved by the first)
 *   E  2FA code replay    6 parallel sign-ins, same code -> exactly 1 accepted
 *   F  recovery code      6 parallel sign-ins, same code -> exactly 1 accepted, 7 codes left
 *   G  T&A calendar       6 parallel "create calendar"   -> exactly 1 calendar
 *   H  T&A milestone      6 parallel "mark done"         -> exactly 1 accepted
 *   I  L/C limit          6 parallel issues of 600 on a 1000 L/C -> exactly 1 issued, 400 left
 *   K  Back-to-Back L/C   6 parallel adds of 400 on a 1000 master -> exactly 2 accepted, total 800
 *   L  tech pack files    6 parallel uploads onto a style holding 12 of 15 -> exactly 3 accepted, 15 rows, 15 files
 *   M  material issues     6 parallel issues of 4 m from 10 m -> exactly 2 accepted, stock 2 m, never negative
 *   N  portal logins       6 parallel logins onto a supplier holding 3 of 5 -> exactly 2 accepted
 *   J  double issue       6 parallel issues of one draft -> exactly 1 accepted, 1 invoice number
 *
 * WARNING: it runs migrate:fresh on the database it connects to. It refuses to run unless
 * the database name contains "test".
 *
 * Usage (from the project root, with the vendor folder installed):
 *   DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=buyingcore_test \
 *   DB_USERNAME=root DB_PASSWORD=secret php tests/mysql/concurrency_check.php
 *
 * Exit code 0 only when every check (A to N) passes.
 */

use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\ProductionService;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

$root = dirname(__DIR__, 2);

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';

foreach (['APP_KEY' => 'base64:coU8ck1kRy6oY7CS+9a3b4tebUpK4T1zQC4oDpcCA6g=', 'BLIND_INDEX_KEY' => 'testing-only-blind-index-key-0123456789abcdef', 'MAIL_MAILER' => 'array', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'BCRYPT_ROUNDS' => '4', 'DB_CONNECTION' => 'mysql'] as $k => $v) {
    if (getenv($k) === false) {
        putenv("$k=$v");
        $_ENV[$k] = $_SERVER[$k] = $v;
    }
}

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = (string) config('database.connections.mysql.database');
$mode = $argv[1] ?? 'run';

if (! str_contains($database, 'test')) {
    fwrite(STDERR, "Refusing to run: database '{$database}' does not contain 'test' and this script wipes it.\n");
    exit(2);
}

// ---------------------------------------------------------------- worker

if ($mode === 'worker') {
    [$scenario, $index, $startAt] = [$argv[2], (int) $argv[3], (float) $argv[4]];
    $fixture = json_decode((string) file_get_contents(sys_get_temp_dir().'/bc_concurrency_fixture.json'), true);

    // Load the account BEFORE the start signal, so every worker holds the same stale copy (for example
    // "no code used yet"). Then only the database-level guards can stop a second use of a code.
    $preloaded = in_array($scenario, ['totp', 'recovery'], true) ? User::query()->findOrFail($fixture[$scenario]['user']) : null;

    while (microtime(true) < $startAt) {
        usleep(200);
    }

    $result = ['ok' => false, 'detail' => ''];

    try {
        switch ($scenario) {
            case 'numbers':
            case 'oversell':
                $customer = User::query()->findOrFail($fixture[$scenario]['customers'][$index]);
                $order = app(OrderService::class)->place($customer, [
                    'customer_name' => 'Buyer '.$index,
                    'delivery_address' => 'Dhaka',
                    'contact_number' => '01712345678',
                    'requested_date' => today()->addDays(20)->toDateString(),
                    'items' => [['product_id' => $fixture[$scenario]['product'], 'quantity' => 100]],
                ], $customer);
                $result = ['ok' => true, 'detail' => $order->order_number];
                break;

            case 'pay':
                $invoice = Invoice::query()->findOrFail($fixture['pay']['invoice']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(InvoiceService::class)->recordPayment($invoice, ['amount' => $fixture['pay']['amount'], 'method' => 'cash'], $admin);
                $result = ['ok' => true, 'detail' => 'recorded'];
                break;

            case 'totp':
            case 'recovery':
                $accepted = app(TwoFactorService::class)->verifyLogin($preloaded, $fixture[$scenario]['code']);
                $result = ['ok' => $accepted, 'detail' => $accepted ? 'accepted' : 'refused'];
                break;

            case 'ta_generate':
                $order = Order::query()->findOrFail($fixture['ta_generate']['order']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(\App\Services\TaService::class)->generate($order, today()->addDays(60)->toDateString(), $admin);
                $result = ['ok' => true, 'detail' => 'generated'];
                break;

            case 'ta_complete':
                $milestone = \App\Models\TaMilestone::query()->findOrFail($fixture['ta_complete']['milestone']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(\App\Services\TaService::class)->complete($milestone, null, $admin);
                $result = ['ok' => true, 'detail' => 'completed'];
                break;

            case 'lc_issue':
            case 'double_issue':
                $shipment = \App\Models\ExportShipment::query()->findOrFail($scenario === 'lc_issue' ? $fixture['lc_issue']['shipments'][$index] : $fixture['double_issue']['shipment']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(\App\Services\ShipmentService::class)->issue($shipment, $admin);
                $result = ['ok' => true, 'detail' => 'issued'];
                break;

            case 'b2b_add':
                $master = \App\Models\ExportLc::query()->findOrFail($fixture['lc2']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(\App\Services\LcService::class)->addBackToBack($master, [
                    'lc_number' => 'B2B-C-'.$index, 'supplier_id' => $fixture['supplier'], 'purpose' => 'fabric', 'issuing_bank' => 'Bank', 'amount' => '400.00',
                    'issue_date' => today()->toDateString(), 'expiry_date' => today()->addDays(30)->toDateString(),
                ], $admin);
                $result = ['ok' => true, 'detail' => 'added'];
                break;

            case 'upload':
                $style = \App\Models\Style::query()->findOrFail($fixture['upload']['style']);
                $admin = User::query()->findOrFail($fixture['admin']);
                $tmp = tempnam(sys_get_temp_dir(), 'bcup');
                file_put_contents($tmp, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n".$index);
                app(\App\Services\TechPackService::class)->upload($style, new \Illuminate\Http\UploadedFile($tmp, "w{$index}.pdf", null, null, true), 'other', $admin);
                $result = ['ok' => true, 'detail' => 'uploaded'];
                break;

            case 'stock_issue':
                $material = \App\Models\Material::query()->findOrFail($fixture['stock']['material']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(\App\Services\MaterialService::class)->issue($material, ['quantity' => '4'], $admin);
                $result = ['ok' => true, 'detail' => 'issued'];
                break;

            case 'portal_login':
                $supplier = \App\Models\Supplier::query()->findOrFail($fixture['portal']['supplier']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(\App\Services\SupplierPortalService::class)->createLogin($supplier, [
                    'name' => 'Login '.$index, 'email' => "login{$index}@example.test", 'username' => 'login-'.$index, 'password' => 'Temp-Password-123',
                ], $admin);
                $result = ['ok' => true, 'detail' => 'created'];
                break;

            case 'gateway_callback':
                config(['gateway.sslcommerz.store_id' => 'cc', 'gateway.sslcommerz.store_password' => 'cc']);
                \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response([
                    'status' => 'VALID', 'tran_id' => $fixture['gateway']['tran_id'], 'currency_type' => 'BDT', 'currency_amount' => '5000.00', 'amount' => '5000.00', 'risk_level' => '0', 'card_type' => 'VISA',
                ], 200)]);
                app(\App\Services\OnlinePaymentService::class)->handleCallback($index % 2 ? 'ipn' : 'success', ['tran_id' => $fixture['gateway']['tran_id'], 'val_id' => 'VAL'.$index, 'status' => 'VALID']);
                $result = ['ok' => true, 'detail' => 'handled'];
                break;

            case 'reverse':
                $payment = Payment::query()->findOrFail($fixture['reverse']['payment']);
                $admin = User::query()->findOrFail($fixture['admin']);
                app(InvoiceService::class)->reversePayment($payment, 'concurrency check', $admin);
                $result = ['ok' => true, 'detail' => 'reversed'];
                break;
        }
    } catch (ValidationException $e) {
        $result = ['ok' => false, 'detail' => 'refused: '.json_encode($e->errors())];
    } catch (Throwable $e) {
        $result = ['ok' => false, 'detail' => 'ERROR '.get_class($e).': '.mb_substr($e->getMessage(), 0, 200), 'error' => true];
    }

    echo json_encode($result);
    exit(0);
}

// ---------------------------------------------------------------- orchestrator

function line(string $text): void
{
    echo $text."\n";
}

function runWorkers(string $scenario, int $count): array
{
    $startAt = microtime(true) + 3.0; // every worker waits for this instant
    $procs = [];

    for ($i = 0; $i < $count; $i++) {
        $cmd = [PHP_BINARY, __FILE__, 'worker', $scenario, (string) $i, sprintf('%.6F', $startAt)];
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $procs[] = [$proc, $pipes];
    }

    $results = [];

    foreach ($procs as [$proc, $pipes]) {
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        proc_close($proc);
        $decoded = json_decode($out, true);
        $results[] = $decoded ?: ['ok' => false, 'detail' => 'no output: '.trim($err.$out), 'error' => true];
    }

    return $results;
}

line("Database: {$database} on ".config('database.connections.mysql.host').':'.config('database.connections.mysql.port'));
line('Server:   '.DB::selectOne('select version() as v')->v);
line('SQL mode: '.DB::selectOne('select @@sql_mode as m')->m);
line('');

Artisan::call('migrate:fresh', ['--force' => true]);
Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\SettingsSeeder', '--force' => true]);
Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\SequenceSeeder', '--force' => true]);

$admin = User::factory()->admin()->create();
$fixture = ['admin' => $admin->id];

// A: order numbers
$product = Product::factory()->create(['unit_price' => '1000.00']);
$fixture['numbers'] = ['product' => $product->id, 'customers' => User::factory()->count(12)->create()->pluck('id')->all()];

// D: oversell
$stock = Product::factory()->stockOnly(100)->create(['unit_price' => '1000.00']);
$fixture['oversell'] = ['product' => $stock->id, 'customers' => User::factory()->count(6)->create()->pluck('id')->all()];

// B and C: an issued invoice, then (for C) one recorded payment
$issue = function (string $price) use ($admin): Invoice {
    $customer = User::factory()->create();
    $product = Product::factory()->create(['unit_price' => $price]);
    $order = app(OrderService::class)->place($customer, [
        'customer_name' => 'Buyer', 'delivery_address' => 'Dhaka', 'contact_number' => '01712345678',
        'requested_date' => today()->addDays(20)->toDateString(),
        'items' => [['product_id' => $product->id, 'quantity' => 100]],
    ], $customer)->load('items');

    app(ProductionService::class)->create($order, [
        'order_item_id' => $order->items->first()->id, 'produced_quantity' => 100, 'status' => ProductionEntry::STATUS_COMPLETED,
    ], $admin);

    $deliveries = app(DeliveryService::class);
    $delivery = $deliveries->create($order, ['items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 100]], 'courier' => 'Own Delivery'], $admin);
    $deliveries->updateStatus($delivery, Delivery::STATUS_IN_TRANSIT, $admin);
    $deliveries->updateStatus($delivery->fresh(), Delivery::STATUS_DELIVERED, $admin);

    $invoices = app(InvoiceService::class);

    return $invoices->issue($invoices->createDraft($order, [], $admin), $admin);
};

$payInvoice = $issue('1000.00');
$fixture['pay'] = ['invoice' => $payInvoice->id, 'amount' => (string) $payInvoice->total];

$revInvoice = $issue('1000.00');
$revPayment = app(InvoiceService::class)->recordPayment($revInvoice, ['amount' => '5000.00', 'method' => 'cash'], $admin);
$fixture['reverse'] = ['invoice' => $revInvoice->id, 'payment' => $revPayment->id];

// E and F: an account with two-factor on
$twoFactor = app(TwoFactorService::class);
$tfTotp = User::factory()->admin()->create();
$secret = $twoFactor->beginSetup($tfTotp);
$recoveryCodes = $twoFactor->confirm($tfTotp, Totp::codeForStep($secret, Totp::currentStep()));
$fixture['totp'] = ['user' => $tfTotp->id, 'code' => Totp::codeForStep($secret, Totp::currentStep() + 1)];
$fixture['recovery'] = ['user' => $tfTotp->id, 'code' => $recoveryCodes[0]];

// G and H: T&A calendar of an order, and one open milestone
$taOrder = Order::factory()->create();
$fixture['ta_generate'] = ['order' => $taOrder->id];
$taOrder2 = Order::factory()->create(); // separate order: G needs one with no milestones at all
$fixture['ta_complete'] = ['milestone' => tap(new \App\Models\TaMilestone(['name' => 'Cutting', 'planned_date' => today()->addDays(3)]), fn ($m) => $m->forceFill(['order_id' => $taOrder2->id])->save())->id];

// I and J: an L/C of 1000.00 USD with six drafts of 600.00, and one more draft that everyone issues
$lcBuyer = User::factory()->create();
$lcRow = app(\App\Services\LcService::class)->create([
    'lc_number' => 'CONC-1', 'kind' => 'master_lc', 'customer_id' => $lcBuyer->id, 'issuing_bank' => 'Bank', 'currency' => 'USD', 'amount' => '1000.00', 'tolerance_percent' => '0',
    'issue_date' => today()->subDays(5)->toDateString(), 'latest_shipment_date' => today()->addDays(30)->toDateString(), 'expiry_date' => today()->addDays(45)->toDateString(), 'payment_terms' => 'at_sight',
], $admin);
$draftPayload = fn (string $price) => [
    'exporter_name' => 'Co', 'exporter_address' => 'Dhaka', 'consignee_name' => 'Buyer', 'consignee_address' => 'Hamburg', 'country_of_destination' => 'Germany',
    'port_of_loading' => 'Chattogram', 'port_of_discharge' => 'Hamburg', 'incoterm' => 'FOB', 'freight_term' => 'collect',
    'lines' => [['style_no' => 'S1', 'description' => 'Shirt', 'color' => '', 'hs_code' => '', 'quantity' => '10', 'unit_price' => $price]],
    'packing' => [['carton_from' => '1', 'carton_to' => '1', 'style_no' => 'S1', 'color' => '', 'sizes' => '', 'pcs_per_carton' => '10', 'net_kg' => '1', 'gross_kg' => '1.2', 'length_cm' => '30', 'width_cm' => '30', 'height_cm' => '30']],
];
$shipmentService = app(\App\Services\ShipmentService::class);
$fixture['lc_issue'] = ['shipments' => []];
for ($i = 0; $i < 6; $i++) {
    $fixture['lc_issue']['shipments'][] = $shipmentService->createDraft($lcRow, $draftPayload('60.00'), $admin)->id;
}
$lcRow2 = app(\App\Services\LcService::class)->create(['lc_number' => 'CONC-2', 'amount' => '100000.00', 'customer_id' => $lcBuyer->id, 'kind' => 'master_lc', 'issuing_bank' => 'Bank', 'currency' => 'USD', 'tolerance_percent' => '0',
    'issue_date' => today()->subDays(5)->toDateString(), 'latest_shipment_date' => today()->addDays(30)->toDateString(), 'expiry_date' => today()->addDays(45)->toDateString(), 'payment_terms' => 'at_sight'], $admin);
$fixture['double_issue'] = ['shipment' => $shipmentService->createDraft($lcRow2, $draftPayload('5.00'), $admin)->id];
$fixture['lc'] = $lcRow->id;
$fixture['lc2'] = $lcRow2->id;
$fixture['supplier'] = \App\Models\Supplier::factory()->create()->id;
$lcRow2->forceFill(['amount' => '1000.00'])->save(); // the second L/C has no shipments, so it can be resized for K

// L: a style that already holds 12 of the 15 allowed files. Start from an empty folder: an earlier aborted run could have left files behind.
\Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('style-files');
$upEnquiry = app(\App\Services\EnquiryService::class)->create($lcBuyer, ['title' => 'Up', 'description' => 'x', 'target_date' => today()->addDays(60)->toDateString(),
    'styles' => [['name' => 'S', 'garment_type' => 'polo', 'fabric' => 'f', 'colors' => 'c', 'size_range' => 's', 'quantity' => '100', 'target_price' => '10.00']]], $lcBuyer);
$upStyle = $upEnquiry->styles()->firstOrFail();
for ($i = 0; $i < 12; $i++) {
    $tmp = tempnam(sys_get_temp_dir(), 'bcup');
    file_put_contents($tmp, "%PDF-1.4\n%%EOF\n".$i);
    app(\App\Services\TechPackService::class)->upload($upStyle, new \Illuminate\Http\UploadedFile($tmp, "pre{$i}.pdf", null, null, true), 'other', $admin);
}
$fixture['upload'] = ['style' => $upStyle->id];

// M: a material holding 10 units; N: a supplier already holding 3 of the 5 allowed portal logins
$stockMaterial = app(\App\Services\MaterialService::class)->create(['code' => 'CC-1', 'name' => 'Concurrency fabric', 'category' => 'fabric', 'unit' => 'm'], $admin);
app(\App\Services\MaterialService::class)->receive($stockMaterial, ['quantity' => '10'], $admin);
$fixture['stock'] = ['material' => $stockMaterial->id];
$portalSupplier = \App\Models\Supplier::factory()->create();
for ($i = 100; $i < 103; $i++) {
    app(\App\Services\SupplierPortalService::class)->createLogin($portalSupplier, ['name' => 'Pre '.$i, 'email' => "pre{$i}@example.test", 'username' => 'pre-'.$i, 'password' => 'Temp-Password-123'], $admin);
}
$fixture['portal'] = ['supplier' => $portalSupplier->id];

// O: an online payment attempt that the success page and the IPN (here: six callers) all try to settle at once
config(['gateway.sslcommerz.store_id' => 'cc', 'gateway.sslcommerz.store_password' => 'cc']);
$gwInvoice = $issue('50.00');
$gwAttempt = (new \App\Models\GatewayPayment)->forceFill([
    'invoice_id' => $gwInvoice->id, 'user_id' => $gwInvoice->customer_id, 'tran_id' => 'BC'.date('ymd').'CC00000000000000AA', 'amount' => '5000.00', 'status' => 'initiated',
]);
$gwAttempt->save();
$fixture['gateway'] = ['invoice' => $gwInvoice->id, 'attempt' => $gwAttempt->id, 'tran_id' => $gwAttempt->tran_id];

file_put_contents(sys_get_temp_dir().'/bc_concurrency_fixture.json', json_encode($fixture));

// Close this process' connection so the workers are the only writers.
DB::disconnect();

$failures = 0;
$report = function (string $name, bool $pass, string $detail) use (&$failures): void {
    if (! $pass) {
        $failures++;
    }
    line(sprintf('%-4s %s', $pass ? 'PASS' : 'FAIL', $name));
    line('     '.$detail);
};

// A
$res = runWorkers('numbers', 12);
$numbers = array_column(array_filter($res, fn ($r) => $r['ok']), 'detail');
$errors = array_filter($res, fn ($r) => ! $r['ok']);
$report('A  12 parallel orders get unique numbers', count($numbers) === 12 && count(array_unique($numbers)) === 12 && $errors === [],
    'created '.count($numbers).', unique '.count(array_unique($numbers)).', failed '.count($errors).($errors ? ' first: '.array_values($errors)[0]['detail'] : ''));

// B
$res = runWorkers('pay', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$inv = Invoice::query()->findOrFail($fixture['pay']['invoice']);
$rows = Payment::query()->where('invoice_id', $inv->id)->count();
$report('B  6 parallel full payments: exactly one is accepted', $ok === 1 && $rows === 1 && (string) $inv->amount_paid === (string) $inv->total && $hard === 0,
    "accepted {$ok}, payment rows {$rows}, amount_paid {$inv->amount_paid} of {$inv->total}, unexpected errors {$hard}");

// C
$res = runWorkers('reverse', 5);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$inv = Invoice::query()->findOrFail($fixture['reverse']['invoice']);
$rows = Payment::query()->where('invoice_id', $inv->id)->count();
$report('C  5 parallel reversals of one payment: exactly one is accepted', $ok === 1 && $rows === 2 && (string) $inv->amount_paid === '0.00' && $hard === 0,
    "accepted {$ok}, payment rows {$rows} (expected 2), amount_paid {$inv->amount_paid}, unexpected errors {$hard}");

// D
$res = runWorkers('oversell', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
foreach ($res as $r) {
    if (! $r['ok'] && ! empty($r['error'])) {
        line('     worker: '.$r['detail']);
    }
}
$orders = Order::query()->whereIn('customer_id', $fixture['oversell']['customers'])->count();
$report('D  6 parallel orders of 100 for a stock of 100: exactly one is accepted', $ok === 1 && $orders === 1 && $hard === 0,
    "accepted {$ok}, orders saved {$orders}, unexpected errors {$hard}");

// E
$res = runWorkers('totp', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$report('E  6 parallel sign-ins with the same 2FA code: exactly one is accepted', $ok === 1 && $hard === 0, "accepted {$ok}, unexpected errors {$hard}");

// F
$res = runWorkers('recovery', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$left = count(User::query()->findOrFail($fixture['recovery']['user'])->two_factor_recovery_codes ?? []);
$report('F  6 parallel sign-ins with the same recovery code: exactly one is accepted', $ok === 1 && $left === 7 && $hard === 0, "accepted {$ok}, recovery codes left {$left} (expected 7), unexpected errors {$hard}");

// G
$res = runWorkers('ta_generate', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$milestones = \App\Models\TaMilestone::query()->where('order_id', $fixture['ta_generate']['order'])->count();
$expected = count(config('buyingcore.ta.template'));
$report('G  6 parallel "create T&A calendar" clicks: exactly one calendar', $ok === 1 && $milestones === $expected && $hard === 0, "accepted {$ok}, milestones {$milestones} (expected {$expected}), unexpected errors {$hard}");

// H
$res = runWorkers('ta_complete', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$logs = \App\Models\ActivityLog::query()->where('action', 'ta.completed')->count();
$report('H  6 parallel "mark done" on one milestone: exactly one is accepted', $ok === 1 && $logs === 1 && $hard === 0, "accepted {$ok}, audit rows {$logs}, unexpected errors {$hard}");

// I
$res = runWorkers('lc_issue', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$lcNow = \App\Models\ExportLc::query()->findOrFail($fixture['lc']);
$issued = \App\Models\ExportShipment::query()->where('export_lc_id', $lcNow->id)->where('status', 'issued')->count();
$left = $lcNow->remainingMinor();
$report('I  6 parallel issues of 600 on a 1000 L/C: exactly one is issued', $ok === 1 && $issued === 1 && $left === 40000 && $hard === 0, "accepted {$ok}, issued {$issued}, left {$left} minor units (expected 40000), unexpected errors {$hard}");

// J
$res = runWorkers('double_issue', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$numbersUsed = \App\Models\ExportShipment::query()->where('id', $fixture['double_issue']['shipment'])->whereNotNull('invoice_number')->count();
$logsIssued = \App\Models\ActivityLog::query()->where('action', 'shipment.issued')->where('entity_id', $fixture['double_issue']['shipment'])->count();
$report('J  6 parallel issues of one draft: exactly one is accepted', $ok === 1 && $numbersUsed === 1 && $logsIssued === 1 && $hard === 0, "accepted {$ok}, numbered {$numbersUsed}, audit rows {$logsIssued}, unexpected errors {$hard}");

// K
$res = runWorkers('b2b_add', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$committed = \App\Models\ExportLc::query()->findOrFail($fixture['lc2'])->activeB2bMinor();
$report('K  6 parallel Back-to-Back L/Cs of 400 on a 1000 master: exactly two are accepted', $ok === 2 && $committed === 80000 && $hard === 0, "accepted {$ok}, committed {$committed} minor units (expected 80000), unexpected errors {$hard}");

// L
$res = runWorkers('upload', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$rowsNow = \App\Models\StyleFile::query()->where('style_id', $fixture['upload']['style'])->get();
$onDisk = $rowsNow->filter(fn ($f) => \Illuminate\Support\Facades\Storage::disk('local')->exists($f->stored_path))->count();
$dirFiles = count(\Illuminate\Support\Facades\Storage::disk('local')->allFiles('style-files/'.$fixture['upload']['style']));
$report('L  6 parallel uploads onto a style holding 12 of 15 files: exactly three are accepted', $ok === 3 && $rowsNow->count() === 15 && $onDisk === 15 && $dirFiles === 15 && $hard === 0, "accepted {$ok}, rows {$rowsNow->count()}, on disk {$dirFiles}, unexpected errors {$hard}");
\Illuminate\Support\Facades\Storage::disk('local')->deleteDirectory('style-files/'.$fixture['upload']['style']);

// M
$res = runWorkers('stock_issue', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$matNow = \App\Models\Material::query()->findOrFail($fixture['stock']['material']);
$consistent = app(\App\Services\MaterialService::class)->isConsistent($matNow);
$report('M  6 parallel issues of 4 m from 10 m of stock: exactly two are accepted, stock never negative', $ok === 2 && $matNow->on_hand_milli === 2000 && $consistent && $hard === 0, "accepted {$ok}, on hand {$matNow->on_hand_milli} milli (expected 2000), consistent {$consistent}, unexpected errors {$hard}");

// N
$res = runWorkers('portal_login', 6);
$ok = count(array_filter($res, fn ($r) => $r['ok']));
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$loginsNow = User::query()->where('supplier_id', $fixture['portal']['supplier'])->count();
$report('N  6 parallel portal logins onto a supplier holding 3 of 5: exactly two are accepted', $ok === 2 && $loginsNow === 5 && $hard === 0, "accepted {$ok}, logins {$loginsNow}, unexpected errors {$hard}");

// O
$res = runWorkers('gateway_callback', 6);
$hard = count(array_filter($res, fn ($r) => ! empty($r['error'])));
$gpNow = \App\Models\GatewayPayment::query()->findOrFail($fixture['gateway']['attempt']);
$gwPayments = \App\Models\Payment::query()->where('invoice_id', $fixture['gateway']['invoice'])->count();
$gwInv = Invoice::query()->findOrFail($fixture['gateway']['invoice']);
$report('O  6 parallel gateway callbacks for one attempt: exactly one payment is recorded', $gpNow->status === 'paid' && $gwPayments === 1 && (string) $gwInv->amount_paid === '5000.00' && $hard === 0, "status {$gpNow->status}, payments {$gwPayments}, paid {$gwInv->amount_paid}, unexpected errors {$hard}");

line('');
line($failures === 0 ? 'ALL CONCURRENCY CHECKS PASSED' : "{$failures} CHECK(S) FAILED");
exit($failures === 0 ? 0 : 1);

<?php

namespace Tests\Feature;

use App\Models\ExportLc;
use App\Models\ExportShipment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\LcService;
use App\Services\ShipmentService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Export L/C, Back-to-Back L/C, shipments, commercial invoice and packing list. */
class CommercialTest extends TestCase
{
    private function lcs(): LcService
    {
        return app(LcService::class);
    }

    private function ships(): ShipmentService
    {
        return app(ShipmentService::class);
    }

    private function lc(array $over = [], ?User $buyer = null): ExportLc
    {
        $buyer ??= $this->customer();

        return $this->lcs()->create($over + [
            'lc_number' => 'LC-'.random_int(100000, 999999), 'kind' => 'master_lc', 'customer_id' => $buyer->id, 'issuing_bank' => 'Buyer Bank',
            'currency' => 'USD', 'amount' => '100000.00', 'tolerance_percent' => '0',
            'issue_date' => today()->subDays(20)->toDateString(), 'latest_shipment_date' => today()->addDays(40)->toDateString(),
            'expiry_date' => today()->addDays(55)->toDateString(), 'payment_terms' => 'at_sight',
        ], $this->admin());
    }

    /** One style of $qty pieces at $price, packed 10 pcs per carton. */
    private function payload(int $qty = 1000, string $price = '4.50', array $over = []): array
    {
        return $over + [
            'exporter_name' => 'BuyingCore Ltd', 'exporter_address' => 'Dhaka', 'consignee_name' => 'Buyer Inc', 'consignee_address' => 'Hamburg',
            'country_of_destination' => 'Germany', 'port_of_loading' => 'Chattogram', 'port_of_discharge' => 'Hamburg', 'incoterm' => 'FOB', 'freight_term' => 'collect',
            'lines' => [['style_no' => 'st-1', 'description' => 'Cotton T-shirt', 'color' => 'Navy', 'hs_code' => '6109.10', 'quantity' => (string) $qty, 'unit_price' => $price]],
            'packing' => [['carton_from' => '1', 'carton_to' => (string) intdiv($qty, 10), 'style_no' => 'ST-1', 'color' => 'Navy', 'sizes' => '', 'pcs_per_carton' => '10',
                'net_kg' => '2.5', 'gross_kg' => '3.1', 'length_cm' => '60', 'width_cm' => '40', 'height_cm' => '30']],
        ];
    }

    private function fails(callable $fn, string $key): ValidationException
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors(), 'got: '.json_encode($e->errors()));

            return $e;
        }
        $this->fail("no validation error on [{$key}]");
    }

    // ---------------------------------------------------------------- L/C

    public function test_an_lc_is_recorded_and_bad_input_is_refused(): void
    {
        $lc = $this->lc();
        $this->assertSame('open', $lc->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'lc.created']);

        $buyer = $this->customer();
        $base = ['lc_number' => 'X-1', 'kind' => 'master_lc', 'customer_id' => $buyer->id, 'issuing_bank' => 'B', 'currency' => 'USD', 'amount' => '100.00', 'tolerance_percent' => '0',
            'issue_date' => today()->toDateString(), 'latest_shipment_date' => today()->addDays(10)->toDateString(), 'expiry_date' => today()->addDays(20)->toDateString(), 'payment_terms' => 'at_sight'];

        foreach ([['amount', '0'], ['amount', '-5'], ['amount', '10.123'], ['amount', 'abc'], ['currency', 'GBP'], ['issuing_bank', ''], ['customer_id', '999999'],
            ['latest_shipment_date', today()->subDay()->toDateString()], ['expiry_date', today()->addDays(5)->toDateString()]] as [$field, $bad]) {
            $this->fails(fn () => $this->lcs()->create([$field => $bad] + $base, $this->admin()), $field);
        }

        $this->fails(fn () => $this->lcs()->create(['lc_number' => $lc->lc_number] + $base, $this->admin()), 'lc_number');
    }

    public function test_back_to_back_lcs_cannot_exceed_the_master(): void
    {
        $lc = $this->lc(['amount' => '1000.00']);
        $supplier = Supplier::factory()->create();
        $b2b = ['lc_number' => 'B2B-1', 'supplier_id' => $supplier->id, 'purpose' => 'fabric', 'issuing_bank' => 'Our Bank', 'amount' => '600.00',
            'issue_date' => today()->toDateString(), 'expiry_date' => today()->addDays(30)->toDateString()];

        $this->lcs()->addBackToBack($lc, $b2b, $this->admin());
        $this->fails(fn () => $this->lcs()->addBackToBack($lc, ['lc_number' => 'B2B-2', 'amount' => '400.01'] + $b2b, $this->admin()), 'amount');
        $this->lcs()->addBackToBack($lc, ['lc_number' => 'B2B-3', 'amount' => '400.00'] + $b2b, $this->admin());
        $this->assertSame(100000, $lc->fresh()->activeB2bMinor());
    }

    // ------------------------------------------------------ calculations

    public function test_amounts_are_calculated_not_typed(): void
    {
        $lc = $this->lc();
        $s = $this->ships()->createDraft($lc, $this->payload(1000, '4.50'), $this->admin());

        $this->assertSame('4500.00', $s->total);
        $this->assertSame('4500.00', $s->lines->first()->amount ?? $s->lines()->first()->amount);
        $this->assertSame('USD', $s->currency);
        $this->assertSame('draft', $s->status);
        $this->assertNull($s->invoice_number);
    }

    public function test_quantity_times_price_is_exact_in_minor_units(): void
    {
        $lc = $this->lc(['amount' => '9999999.00']);
        $p = $this->payload(30, '0.10');
        $p['lines'][] = ['style_no' => 'st-2', 'description' => 'Polo', 'color' => '', 'hs_code' => '', 'quantity' => '3', 'unit_price' => '0.07'];
        $p['packing'][0]['carton_to'] = '3';
        $p['packing'][] = ['carton_from' => '4', 'carton_to' => '4', 'style_no' => 'st-2', 'color' => '', 'sizes' => '', 'pcs_per_carton' => '3', 'net_kg' => '1', 'gross_kg' => '1.2', 'length_cm' => '30', 'width_cm' => '30', 'height_cm' => '30'];

        $s = $this->ships()->createDraft($lc, $p, $this->admin());

        $this->assertSame('3.21', $s->total); // 30 x 0.10 + 3 x 0.07, no float drift
    }

    public function test_freight_and_insurance_follow_the_incoterm(): void
    {
        $lc = $this->lc();
        $svc = $this->ships();

        $this->fails(fn () => $svc->createDraft($lc, $this->payload(100, '1.00', ['freight_amount' => '50']), $this->admin()), 'freight_amount');
        $this->fails(fn () => $svc->createDraft($lc, $this->payload(100, '1.00', ['incoterm' => 'CFR']), $this->admin()), 'freight_amount');
        $this->fails(fn () => $svc->createDraft($lc, $this->payload(100, '1.00', ['incoterm' => 'CFR', 'freight_amount' => '5', 'insurance_amount' => '1']), $this->admin()), 'insurance_amount');
        $this->fails(fn () => $svc->createDraft($lc, $this->payload(100, '1.00', ['incoterm' => 'CIF', 'freight_amount' => '5']), $this->admin()), 'insurance_amount');

        $s = $svc->createDraft($lc, $this->payload(100, '1.00', ['incoterm' => 'CIF', 'freight_amount' => '12.50', 'insurance_amount' => '2.25']), $this->admin());
        $this->assertSame('114.75', $s->total);
    }

    public function test_packing_totals_weights_and_cbm(): void
    {
        $lc = $this->lc();
        $s = $this->ships()->createDraft($lc, $this->payload(1000), $this->admin());
        $t = $s->fresh('packingRows')->packingTotals();

        $this->assertSame(100, $t['cartons']);
        $this->assertSame(1000, $t['pieces']);
        $this->assertSame(250000, $t['net_g']);
        $this->assertSame(310000, $t['gross_g']);
        $this->assertSame(7200, $t['cbm_milli']); // 100 x 0.072 m3
        $this->assertSame('310.000', ExportShipment::kg($t['gross_g']));
        $this->assertSame('7.200', ExportShipment::cbm($t['cbm_milli']));
    }

    // ------------------------------------------------------------ rejects

    public function test_bad_lines_and_packing_rows_are_refused(): void
    {
        $lc = $this->lc();
        $admin = $this->admin();
        $svc = $this->ships();

        $cases = [
            'lines.0.quantity' => fn (&$p) => $p['lines'][0]['quantity'] = '0',
            'lines.0.quantity ' => fn (&$p) => $p['lines'][0]['quantity'] = '1.5',
            'lines.0.unit_price' => fn (&$p) => $p['lines'][0]['unit_price'] = '0',
            'lines.0.unit_price ' => fn (&$p) => $p['lines'][0]['unit_price'] = '1.234',
            'lines.0.hs_code' => fn (&$p) => $p['lines'][0]['hs_code'] = 'abc',
            'lines.0.style_no' => fn (&$p) => $p['lines'][0]['style_no'] = '',
            'packing.0.carton_to' => fn (&$p) => $p['packing'][0]['carton_to'] = '0',
            'packing.0.gross_kg' => fn (&$p) => $p['packing'][0]['gross_kg'] = '2.0',
            'packing.0.net_kg' => fn (&$p) => $p['packing'][0]['net_kg'] = '1.2345',
            'packing.0.length_cm' => fn (&$p) => $p['packing'][0]['length_cm'] = '0',
            'packing.0.style_no' => fn (&$p) => $p['packing'][0]['style_no'] = 'NOPE',
            'packing.0.pcs_per_carton' => fn (&$p) => [$p['packing'][0]['sizes'] = 'S:5, M:4'],
            'exporter_name' => fn (&$p) => $p['exporter_name'] = '  ',
            'incoterm' => fn (&$p) => $p['incoterm'] = 'EXW',
            'invoice_date' => fn (&$p) => $p['invoice_date'] = today()->addDay()->toDateString(),
            'exchange_rate' => fn (&$p) => $p['exchange_rate'] = '-3',
        ];

        foreach ($cases as $key => $mutate) {
            $p = $this->payload();
            $mutate($p);
            $this->fails(fn () => $svc->createDraft($lc, $p, $admin), trim($key));
        }

        $dup = $this->payload();
        $dup['lines'][] = $dup['lines'][0];
        $this->fails(fn () => $svc->createDraft($lc, $dup, $admin), 'lines.1.style_no');

        $overlap = $this->payload();
        $overlap['packing'][] = ['carton_from' => '50', 'carton_to' => '60'] + $overlap['packing'][0];
        $this->fails(fn () => $svc->createDraft($lc, $overlap, $admin), 'packing.1.carton_from');

        $this->assertSame(0, ExportShipment::query()->count(), 'a refused draft must leave nothing behind');
    }

    // ------------------------------------------------------------ L/C limit

    public function test_the_lc_limit_with_tolerance_is_exact(): void
    {
        $lc = $this->lc(['amount' => '1000.00', 'tolerance_percent' => '5']); // limit 1050.00
        $svc = $this->ships();
        $admin = $this->admin();

        $this->fails(fn () => $svc->createDraft($lc, $this->payload(10, '105.01'), $admin), 'lines');
        $ok = $svc->createDraft($lc, $this->payload(10, '105.00'), $admin);
        $this->assertSame('1050.00', $ok->total);

        $svc->issue($ok, $admin);
        $this->assertSame(0, $lc->fresh()->remainingMinor());

        $this->fails(fn () => $svc->createDraft($lc, $this->payload(10, '0.10'), $admin), 'lines');
    }

    public function test_drafts_do_not_use_the_lc_but_issuing_does_and_cancelling_releases(): void
    {
        $lc = $this->lc(['amount' => '1000.00']);
        $svc = $this->ships();
        $admin = $this->admin();

        $a = $svc->createDraft($lc, $this->payload(100, '6.00'), $admin);
        $b = $svc->createDraft($lc, $this->payload(100, '6.00'), $admin);
        $this->assertSame(100000, $lc->fresh()->remainingMinor());

        $svc->issue($a, $admin);
        $this->assertSame(40000, $lc->fresh()->remainingMinor());

        $issueB = $this->fails(fn () => $svc->issue($b, $admin), 'issue');
        $this->assertStringContainsString('more than what is left', implode(' ', $issueB->errors()['issue']));
        $this->assertSame('draft', $b->fresh()->status);

        $svc->cancel($a->fresh(), 'Buyer postponed', $admin);
        $this->assertSame(100000, $lc->fresh()->remainingMinor());
        $svc->issue($b, $admin);
    }

    // ------------------------------------------------------------ issue

    public function test_issue_numbers_locks_and_refuses_edits(): void
    {
        $lc = $this->lc();
        $admin = $this->admin();
        $s = $this->ships()->createDraft($lc, $this->payload(), $admin);

        $issued = $this->ships()->issue($s, $admin);
        $this->assertSame('issued', $issued->status);
        $this->assertMatchesRegularExpression('/^CI-\d{4}-\d{4}$/', $issued->invoice_number);
        $this->assertSame(today()->toDateString(), $issued->invoice_date->toDateString());

        $this->fails(fn () => $this->ships()->updateDraft($issued, $this->payload(), $admin), 'status');
        $this->fails(fn () => $this->ships()->issue($issued, $admin), 'status');

        $next = $this->ships()->createDraft($lc, $this->payload(100), $admin);
        $this->assertNotSame($issued->invoice_number, $this->ships()->issue($next, $admin)->invoice_number);
    }

    public function test_issue_is_blocked_by_gaps_quantity_mismatch_and_dates(): void
    {
        $lc = $this->lc();
        $admin = $this->admin();
        $svc = $this->ships();

        // packing holds fewer pieces than invoiced
        $p = $this->payload(1000);
        $p['packing'][0]['carton_to'] = '90';
        $s = $svc->createDraft($lc, $p, $admin);
        $e = $this->fails(fn () => $svc->issue($s, $admin), 'issue');
        $this->assertStringContainsString('1,000 pcs but the packing list holds 900', implode(' ', $e->errors()['issue']));

        // carton numbers with a gap
        $p = $this->payload(1000);
        $p['packing'] = [$p['packing'][0]];
        $p['packing'][0]['carton_from'] = '2';
        $p['packing'][0]['carton_to'] = '101';
        $s2 = $svc->createDraft($lc, $p, $admin);
        $e = $this->fails(fn () => $svc->issue($s2, $admin), 'issue');
        $this->assertStringContainsString('gap', implode(' ', $e->errors()['issue']));

        // no packing list at all
        $p = $this->payload();
        $p['packing'] = [];
        $s3 = $svc->createDraft($lc, $p, $admin);
        $this->fails(fn () => $svc->issue($s3, $admin), 'issue');

        // latest shipment date passed
        $late = $this->lc(['issue_date' => today()->subDays(30)->toDateString(), 'latest_shipment_date' => today()->addDay()->toDateString(), 'expiry_date' => today()->addDays(10)->toDateString()]);
        $s4 = $svc->createDraft($late, $this->payload(), $admin);
        $late->forceFill(['latest_shipment_date' => today()->subDay()->toDateString()])->save();
        $e = $this->fails(fn () => $svc->issue($s4, $admin), 'issue');
        $this->assertStringContainsString('latest shipment date', implode(' ', $e->errors()['issue']));

        $this->assertSame(0, ExportShipment::query()->where('status', 'issued')->count());
    }

    public function test_a_closed_or_cancelled_lc_takes_no_new_shipments(): void
    {
        $lc = $this->lc();
        $this->lcs()->close($lc, 'done', $this->admin());
        $this->fails(fn () => $this->ships()->createDraft($lc->fresh(), $this->payload(), $this->admin()), 'lines');
    }

    public function test_an_lc_with_shipments_cannot_be_cancelled_or_shrunk_below_use(): void
    {
        $lc = $this->lc(['amount' => '10000.00']);
        $admin = $this->admin();
        $s = $this->ships()->createDraft($lc, $this->payload(1000, '4.50'), $admin);
        $this->ships()->issue($s, $admin);

        $this->fails(fn () => $this->lcs()->cancel($lc->fresh(), 'x', $admin), 'reason');
        $this->fails(fn () => $this->lcs()->update($lc->fresh(), $this->updateData($lc, ['amount' => '4499.99']), $admin), 'amount');
        $this->fails(fn () => $this->lcs()->update($lc->fresh(), $this->updateData($lc, ['currency' => 'EUR']), $admin), 'currency');
        $this->lcs()->update($lc->fresh(), $this->updateData($lc, ['amount' => '4500.00']), $admin);
    }

    private function updateData(ExportLc $lc, array $over): array
    {
        return $over + ['kind' => $lc->kind, 'issuing_bank' => $lc->issuing_bank, 'currency' => $lc->currency, 'amount' => (string) $lc->amount, 'tolerance_percent' => '0',
            'issue_date' => $lc->issue_date->toDateString(), 'latest_shipment_date' => $lc->latest_shipment_date->toDateString(), 'expiry_date' => $lc->expiry_date->toDateString(), 'payment_terms' => 'at_sight'];
    }

    // ------------------------------------------------------------ shipping

    public function test_shipping_details_and_marking_shipped(): void
    {
        $lc = $this->lc();
        $admin = $this->admin();
        $s = $this->ships()->createDraft($lc, $this->payload(), $admin);

        $this->fails(fn () => $this->ships()->recordShipping($s, [], false, $admin), 'status'); // still a draft

        $this->ships()->issue($s, $admin);
        $this->fails(fn () => $this->ships()->recordShipping($s->fresh(), ['bl_number' => '', 'bl_date' => ''], true, $admin), 'bl_number');
        $this->fails(fn () => $this->ships()->recordShipping($s->fresh(), ['bl_number' => 'B1', 'bl_date' => today()->addDay()->toDateString()], true, $admin), 'bl_date');
        $this->fails(fn () => $this->ships()->recordShipping($s->fresh(), ['bl_number' => 'B1', 'bl_date' => today()->subDays(60)->toDateString()], true, $admin), 'bl_date');
        $this->fails(fn () => $this->ships()->recordShipping($s->fresh(), ['bl_number' => 'B<1>', 'bl_date' => today()->toDateString()], true, $admin), 'bl_number');

        $lc->forceFill(['latest_shipment_date' => today()->subDay()->toDateString()])->save();
        $this->fails(fn () => $this->ships()->recordShipping($s->fresh(), ['bl_number' => 'B1', 'bl_date' => today()->toDateString()], true, $admin), 'bl_date');
        $lc->forceFill(['latest_shipment_date' => today()->addDays(5)->toDateString()])->save();

        $done = $this->ships()->recordShipping($s->fresh(), ['bl_number' => 'ocean 77', 'bl_date' => today()->toDateString(), 'vessel' => 'MV Test', 'exp_number' => 'exp/12', 'exp_date' => today()->toDateString()], true, $admin);
        $this->assertSame('shipped', $done->status);
        $this->assertSame('OCEAN 77', $done->bl_number);

        // the bank's EXP details can still be added after shipping, but the B/L cannot be changed
        $later = $this->ships()->recordShipping($done, ['bl_number' => 'CHANGED', 'exp_number' => 'EXP-99'], false, $admin);
        $this->assertSame('OCEAN 77', $later->bl_number);
        $this->assertSame('EXP-99', $later->exp_number);
    }

    public function test_cancel_needs_a_reason_and_keeps_the_number(): void
    {
        $lc = $this->lc();
        $admin = $this->admin();
        $s = $this->ships()->createDraft($lc, $this->payload(), $admin);
        $this->ships()->issue($s, $admin);
        $number = $s->fresh()->invoice_number;

        $this->fails(fn () => $this->ships()->cancel($s->fresh(), '  ', $admin), 'reason');
        $c = $this->ships()->cancel($s->fresh(), 'Buyer cancelled', $admin);
        $this->assertSame('cancelled', $c->status);
        $this->assertSame($number, $c->invoice_number);
        $this->fails(fn () => $this->ships()->cancel($c, 'again', $admin), 'reason');
    }

    public function test_exchange_rate_is_kept_and_gives_a_bdt_equivalent(): void
    {
        $lc = $this->lc();
        $s = $this->ships()->createDraft($lc, $this->payload(1000, '4.50', ['exchange_rate' => '121.5']), $this->admin());
        $this->assertSame('121.5000', $s->fresh()->exchange_rate);
        $this->assertSame('546750.00', $s->fresh()->bdtEquivalent());

        $bdt = $this->lc(['currency' => 'BDT']);
        $this->fails(fn () => $this->ships()->createDraft($bdt, $this->payload(10, '1.00', ['exchange_rate' => '1']), $this->admin()), 'exchange_rate');
    }

    // ---------------------------------------------------------------- HTTP

    public function test_only_staff_with_the_commercial_permission_reach_the_pages(): void
    {
        $lc = $this->lc();
        $s = $this->ships()->createDraft($lc, $this->payload(), $this->admin());
        $allowed = $this->staff(['commercial']);
        $denied = $this->staff(['orders', 'merchandising']);
        $customer = $lc->customer;

        foreach ([route('admin.lc.index'), route('admin.lc.show', $lc), route('admin.shipments.index'), route('admin.shipments.show', $s), route('admin.shipments.create', $lc),
            route('admin.shipments.edit', $s), route('admin.shipments.document', [$s, 'invoice']), route('admin.shipments.document.pdf', [$s, 'packing-list'])] as $url) {
            $this->actingAs($allowed)->get($url)->assertOk();
            $this->actingAs($denied)->get($url)->assertForbidden();
            $this->actingAs($customer)->get($url)->assertStatus(403);
        }

        $this->actingAs($denied)->post(route('admin.shipments.issue', $s))->assertForbidden();
        $this->assertSame('draft', $s->fresh()->status);
    }

    public function test_the_full_flow_through_the_browser_forms(): void
    {
        $staff = $this->staff(['commercial']);
        $buyer = $this->customer();

        $this->actingAs($staff)->post(route('admin.lc.store'), [
            'lc_number' => 'WEB-1', 'kind' => 'master_lc', 'customer_id' => $buyer->id, 'issuing_bank' => 'B', 'currency' => 'USD', 'amount' => '50000.00', 'tolerance_percent' => '0',
            'issue_date' => today()->subDays(5)->toDateString(), 'latest_shipment_date' => today()->addDays(30)->toDateString(), 'expiry_date' => today()->addDays(45)->toDateString(), 'payment_terms' => 'at_sight',
        ])->assertRedirect();
        $lc = ExportLc::query()->where('lc_number', 'WEB-1')->firstOrFail();

        $this->actingAs($staff)->post(route('admin.shipments.store', $lc), $this->payload(200, '3.00'))->assertRedirect();
        $s = ExportShipment::query()->firstOrFail();
        $this->actingAs($staff)->get(route('admin.shipments.show', $s))->assertOk()->assertSee('600.00');

        $this->actingAs($staff)->post(route('admin.shipments.issue', $s))->assertRedirect(route('admin.shipments.show', $s));
        $s->refresh();
        $this->assertSame('issued', $s->status);

        foreach (array_keys(ExportShipment::DOCUMENTS) as $doc) {
            $this->actingAs($staff)->get(route('admin.shipments.document', [$s, $doc]))->assertOk()->assertSee($s->invoice_number);
            $res = $this->actingAs($staff)->get(route('admin.shipments.document.pdf', [$s, $doc]));
            $res->assertOk();
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }

        $this->actingAs($staff)->get(route('admin.shipments.document', [$s, 'nonsense']))->assertNotFound();

        $this->actingAs($staff)->post(route('admin.shipments.cancel', $s), ['reason' => 'test'])->assertRedirect();
        $this->actingAs($staff)->get(route('admin.shipments.document', [$s->fresh(), 'invoice']))->assertNotFound();
    }

    public function test_form_errors_come_back_with_the_input(): void
    {
        $staff = $this->staff(['commercial']);
        $lc = $this->lc();
        $p = $this->payload(100, '1.234');

        $this->actingAs($staff)->from(route('admin.shipments.create', $lc))->post(route('admin.shipments.store', $lc), $p)
            ->assertRedirect(route('admin.shipments.create', $lc))->assertSessionHasErrors('lines.0.unit_price');
        $this->assertSame(0, ExportShipment::query()->count());
    }

    public function test_draft_documents_are_marked_draft(): void
    {
        $staff = $this->staff(['commercial']);
        $s = $this->ships()->createDraft($this->lc(), $this->payload(), $this->admin());

        $this->actingAs($staff)->get(route('admin.shipments.document', [$s, 'invoice']))->assertOk()->assertSee('DRAFT')->assertSee('USD 4,500.00');
    }

    public function test_the_amount_in_words_matches_the_total(): void
    {
        $s = $this->ships()->createDraft($this->lc(), $this->payload(1000, '4.50'), $this->admin());
        $this->actingAs($this->staff(['commercial']))->get(route('admin.shipments.document', [$s, 'invoice']))
            ->assertSee(app(\App\Services\AmountInWords::class)->toCommercialWords('4500.00', 'USD'), false);
    }
}

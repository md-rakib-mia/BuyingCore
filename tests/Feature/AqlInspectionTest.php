<?php

namespace Tests\Feature;

use App\Models\QcInspection;
use App\Services\QcService;
use App\Support\AqlPlan;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** AQL plans and the calculated verdict. The plan table is a transcription: see the note in AqlPlan. */
class AqlInspectionTest extends TestCase
{
    private function data(array $o = []): array
    {
        return array_merge([
            'inspection_type' => 'final', 'inspected_on' => today()->toDateString(), 'lot_size' => '10000',
            'aql_major' => '2.5', 'aql_minor' => '4.0', 'remarks' => 'Test',
            'defects' => [['severity' => 'major', 'description' => 'Broken stitch', 'quantity' => '2'], ['severity' => 'minor', 'description' => 'Loose thread', 'quantity' => '5']],
        ], $o);
    }

    private function fails(array $o, string $key): void
    {
        try {
            app(QcService::class)->recordAql($this->placeOrder(), $this->data($o), $this->admin());
            $this->fail('Expected a validation error on '.$key);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_the_sample_report_plan_is_reproduced(): void
    {
        // 10,000-piece lot: code L, 200 pieces, Major 2.5 accept 10, Minor 4.0 accept 14.
        $this->assertSame(['letter' => 'L', 'sample' => 200, 'accept' => 10, 'reject' => 11], AqlPlan::for(10000, '2.5'));
        $this->assertSame(['letter' => 'L', 'sample' => 200, 'accept' => 14, 'reject' => 15], AqlPlan::for(10000, '4.0'));
    }

    public function test_band_edges_pick_the_right_code_letter(): void
    {
        foreach ([[151, 'G'], [280, 'G'], [281, 'H'], [500, 'H'], [501, 'J'], [1200, 'J'], [1201, 'K'], [3200, 'K'], [3201, 'L'], [10000, 'L'], [10001, 'M'], [35000, 'M'], [35001, 'N'], [150000, 'N'], [150001, 'P'], [500000, 'P'], [500001, 'Q']] as [$lot, $letter]) {
            $this->assertSame($letter, AqlPlan::for($lot, '2.5')['letter'], "lot {$lot}");
        }
    }

    public function test_unsupported_lots_and_aqls_have_no_plan(): void
    {
        $this->assertNull(AqlPlan::for(150, '2.5'));
        $this->assertNull(AqlPlan::for(0, '2.5'));
        $this->assertNull(AqlPlan::for(-5, '2.5'));
        $this->assertNull(AqlPlan::for(1000, '1.5'));
        $this->assertNull(AqlPlan::for(1000, '2.50'));
    }

    public function test_the_table_is_internally_consistent(): void
    {
        foreach (AqlPlan::table() as $aql => $plans) {
            $lastSample = 0;
            $lastAc = 0;
            foreach (AqlPlan::letters() as $letter) {
                [$n, $ac] = $plans[$letter];
                $this->assertGreaterThanOrEqual($lastSample, $n, "{$aql} {$letter} sample must not shrink");
                $this->assertGreaterThanOrEqual($lastAc, $ac, "{$aql} {$letter} accept must not shrink");
                // Statistical sanity: at a lot quality equal to the AQL, a plan should accept roughly 94-99.5% of lots
                // (the published Z1.4 plans all fall in this band). A mistyped cell would normally fall outside it.
                $pa = $this->binomialCdf($n, (float) $aql / 100, $ac);
                $this->assertGreaterThanOrEqual(0.94, $pa, "{$aql} {$letter} accept too strict (Pa {$pa})");
                $this->assertLessThanOrEqual(0.995, $pa, "{$aql} {$letter} accept too lenient (Pa {$pa})");
                $lastSample = $n;
                $lastAc = $ac;
            }
        }
        // 4.0 never accepts fewer than 2.5 for the same letter.
        foreach (AqlPlan::letters() as $letter) {
            $this->assertGreaterThanOrEqual(AqlPlan::table()['2.5'][$letter][1], AqlPlan::table()['4.0'][$letter][1]);
        }
    }

    private function binomialCdf(int $n, float $p, int $c): float
    {
        $sum = 0.0;
        for ($k = 0; $k <= $c; $k++) {
            $coef = 1.0;
            for ($j = 1; $j <= $k; $j++) {
                $coef *= ($n - $k + $j) / $j;
            }
            $sum += $coef * ($p ** $k) * ((1 - $p) ** ($n - $k));
        }

        return $sum;
    }

    public function test_a_clean_inspection_passes_and_stores_the_plan(): void
    {
        $i = app(QcService::class)->recordAql($this->placeOrder(), $this->data(), $this->staff(['qc']));

        $this->assertSame(200, $i->sample_size);
        $this->assertSame(QcInspection::RESULT_PASSED, $i->result);
        $this->assertSame(10, $i->accept_major);
        $this->assertSame(14, $i->accept_minor);
        $this->assertSame('L', $i->code_letter);
        $this->assertTrue($i->isAql());
        $this->assertSame(2, $i->major_defects);
        $this->assertSame(5, $i->minor_defects);
        $this->assertCount(2, $i->defects);
        $this->assertDatabaseHas('activity_logs', ['action' => 'qc.recorded']);
    }

    public function test_limits_are_inclusive_at_accept_and_fail_at_reject(): void
    {
        $svc = app(QcService::class);
        $order = $this->placeOrder();
        $mk = fn (int $maj, int $min, int $cri = 0) => $this->data(['defects' => array_values(array_filter([
            $maj ? ['severity' => 'major', 'description' => 'a', 'quantity' => (string) $maj] : null,
            $min ? ['severity' => 'minor', 'description' => 'b', 'quantity' => (string) $min] : null,
            $cri ? ['severity' => 'critical', 'description' => 'c', 'quantity' => (string) $cri] : null,
        ]))]);

        $this->assertSame('passed', $svc->recordAql($order, $mk(10, 14), $this->admin())->result);   // exactly Ac
        $this->assertSame('failed', $svc->recordAql($order, $mk(11, 0), $this->admin())->result);    // Re major
        $this->assertSame('failed', $svc->recordAql($order, $mk(0, 15), $this->admin())->result);    // Re minor
        $this->assertSame('failed', $svc->recordAql($order, $mk(0, 0, 1), $this->admin())->result);  // any critical
    }

    public function test_defect_lines_of_the_same_class_add_up(): void
    {
        $i = app(QcService::class)->recordAql($this->placeOrder(), $this->data(['defects' => [
            ['severity' => 'major', 'description' => 'a', 'quantity' => '6'],
            ['severity' => 'major', 'description' => 'b', 'quantity' => '5'],
        ]]), $this->admin());

        $this->assertSame(11, $i->major_defects);
        $this->assertSame('failed', $i->result);
    }

    public function test_spare_blank_rows_are_ignored(): void
    {
        $i = app(QcService::class)->recordAql($this->placeOrder(), $this->data(['defects' => [
            ['severity' => 'major', 'description' => '', 'quantity' => ''],
            ['severity' => 'minor', 'description' => 'x', 'quantity' => '1'],
            ['severity' => 'major', 'description' => null, 'quantity' => null],
        ]]), $this->admin());

        $this->assertCount(1, $i->defects);
    }

    public function test_a_huge_lot_with_swapped_aqls_inspects_the_larger_sample(): void
    {
        // Major 4.0 -> 315 pcs, Minor 2.5 -> 500 pcs at 50,000 pcs. Both classes are judged on the same 500-piece sample.
        $i = app(QcService::class)->recordAql($this->placeOrder(), $this->data(['lot_size' => '50000', 'aql_major' => '4.0', 'aql_minor' => '2.5', 'defects' => []]), $this->admin());
        $this->assertSame(500, $i->sample_size);
        $this->assertSame(21, $i->accept_major);
        $this->assertSame(21, $i->accept_minor);
    }

    public function test_an_inspection_with_no_defects_passes(): void
    {
        $i = app(QcService::class)->recordAql($this->placeOrder(), $this->data(['defects' => []]), $this->admin());
        $this->assertSame('passed', $i->result);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->fails(['lot_size' => '150'], 'lot_size');
        $this->fails(['lot_size' => '0'], 'lot_size');
        $this->fails(['lot_size' => 'abc'], 'lot_size');
        $this->fails(['aql_major' => '1.0'], 'aql_major');
        $this->fails(['aql_minor' => ''], 'aql_minor');
        $this->fails(['inspection_type' => 'x'], 'inspection_type');
        $this->fails(['inspected_on' => today()->addDay()->toDateString()], 'inspected_on');
        $this->fails(['defects' => [['severity' => 'huge', 'description' => 'a', 'quantity' => '1']]], 'defects.0.severity');
        $this->fails(['defects' => [['severity' => 'major', 'description' => 'a', 'quantity' => '0']]], 'defects.0.quantity');
        $this->fails(['defects' => [['severity' => 'major', 'description' => 'a', 'quantity' => '-2']]], 'defects.0.quantity');
        $this->fails(['defects' => [['severity' => 'major', 'description' => '', 'quantity' => '2']]], 'defects.0.description');
        $this->fails(['defects' => [['severity' => 'major', 'description' => 'a', 'quantity' => '201']]], 'defects');   // more than the 200-piece sample
    }

    public function test_the_sample_cap_counts_all_classes_together(): void
    {
        $this->fails(['defects' => [
            ['severity' => 'major', 'description' => 'a', 'quantity' => '100'],
            ['severity' => 'minor', 'description' => 'b', 'quantity' => '101'],
        ]], 'defects');
        $ok = app(QcService::class)->recordAql($this->placeOrder(), $this->data(['defects' => [
            ['severity' => 'major', 'description' => 'a', 'quantity' => '100'],
            ['severity' => 'minor', 'description' => 'b', 'quantity' => '100'],
        ]]), $this->admin());
        $this->assertSame('failed', $ok->result);
    }

    public function test_a_cancelled_order_cannot_be_inspected(): void
    {
        $order = $this->placeOrder();
        $order->forceFill(['status' => \App\Models\Order::STATUS_CANCELLED])->save();
        try {
            app(QcService::class)->recordAql($order, $this->data(), $this->admin());
            $this->fail('Expected rejection.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }
    }

    public function test_the_plan_cannot_be_forced_through_the_form(): void
    {
        $order = $this->placeOrder();
        $this->actingAs($this->staff(['qc']))->post(route('admin.qc.aql.store'), [
            'order' => $order->id, 'inspection_type' => 'final', 'inspected_on' => today()->toDateString(), 'lot_size' => '10000',
            'aql_major' => '2.5', 'aql_minor' => '4.0', 'sample_size' => '1', 'result' => 'passed', 'accept_major' => '999',
            'defects' => [['severity' => 'major', 'description' => 'x', 'quantity' => '11']],
        ])->assertRedirect();

        $i = QcInspection::query()->latest('id')->first();
        $this->assertSame(200, $i->sample_size);
        $this->assertSame(10, $i->accept_major);
        $this->assertSame('failed', $i->result);
    }

    public function test_pages_report_and_pdf_render_and_need_the_qc_permission(): void
    {
        $order = $this->placeOrder();
        $i = app(QcService::class)->recordAql($order, $this->data(), $this->admin());
        $qc = $this->staff(['qc']);

        $this->actingAs($qc)->get(route('admin.qc.aql.create'))->assertOk();
        $this->actingAs($qc)->get(route('admin.qc.aql.create', ['order' => $order->id]))->assertOk()->assertSee('Built-in plans');
        $this->actingAs($qc)->get(route('admin.qc.show', $i))->assertOk()->assertSee('Broken stitch')->assertSee('Print report');
        $this->actingAs($qc)->get(route('admin.qc.report', $i))->assertOk()->assertSee('Inspection Report')->assertSee('PASSED');
        $pdf = $this->actingAs($qc)->get(route('admin.qc.report.pdf', $i));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $other = $this->staff(['orders']);
        $this->actingAs($other)->get(route('admin.qc.aql.create'))->assertForbidden();
        $this->actingAs($other)->get(route('admin.qc.report', $i))->assertForbidden();
        $this->actingAs($other)->get(route('admin.qc.report.pdf', $i))->assertForbidden();
        $this->actingAs($other)->post(route('admin.qc.aql.store'), [])->assertForbidden();
    }

    public function test_defects_text_is_escaped_in_the_report(): void
    {
        $i = app(QcService::class)->recordAql($this->placeOrder(), $this->data(['defects' => [['severity' => 'minor', 'description' => '<script>alert(1)</script>', 'quantity' => '1']]]), $this->admin());
        $this->actingAs($this->admin())->get(route('admin.qc.report', $i))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }
}

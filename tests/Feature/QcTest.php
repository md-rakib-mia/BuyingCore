<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\QcInspection;
use App\Services\QcService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * QC inspections: recording rules, defect rate, immutability, permissions.
 */
class QcTest extends TestCase
{
    private function payload(array $override = []): array
    {
        return array_merge([
            'inspection_type' => 'final',
            'inspected_on' => today()->toDateString(),
            'lot_size' => '500',
            'sample_size' => '50',
            'critical_defects' => '0',
            'major_defects' => '1',
            'minor_defects' => '2',
            'result' => 'passed',
            'remarks' => 'Loose threads on two pieces.',
        ], $override);
    }

    public function test_an_inspection_is_recorded_with_the_inspector_and_a_defect_rate(): void
    {
        $order = $this->placeOrder();
        $inspector = $this->staff(['qc']);

        $inspection = app(QcService::class)->record($order, $this->payload(), $inspector);

        $this->assertSame($inspector->id, $inspection->inspector_id);
        $this->assertSame(3, $inspection->totalDefects());
        $this->assertSame(6.0, $inspection->defectRate());
        $this->assertSame('Final', $inspection->typeLabel());
        $this->assertDatabaseHas('activity_logs', ['action' => 'qc.recorded']);
    }

    public function test_a_lot_with_a_critical_defect_cannot_be_recorded_as_passed(): void
    {
        $order = $this->placeOrder();
        $service = app(QcService::class);

        try {
            $service->record($order, $this->payload(['critical_defects' => '1']), $this->admin());
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('result', $e->errors());
        }

        $failed = $service->record($order, $this->payload(['critical_defects' => '1', 'result' => 'failed']), $this->admin());
        $this->assertSame(QcInspection::RESULT_FAILED, $failed->result);
    }

    public function test_impossible_numbers_are_refused(): void
    {
        $order = $this->placeOrder();
        $service = app(QcService::class);

        $bad = [
            'sample bigger than lot' => [['lot_size' => '10', 'sample_size' => '20'], 'sample_size'],
            'defects exceed sample' => [['sample_size' => '5', 'minor_defects' => '9'], 'critical_defects'],
            'zero lot' => [['lot_size' => '0'], 'lot_size'],
            'negative defects' => [['major_defects' => '-1'], 'major_defects'],
            'text sample' => [['sample_size' => 'many'], 'sample_size'],
            'unknown type' => [['inspection_type' => 'random'], 'inspection_type'],
            'unknown result' => [['result' => 'maybe'], 'result'],
            'future date' => [['inspected_on' => today()->addDay()->toDateString()], 'inspected_on'],
        ];

        foreach ($bad as $label => [$override, $field]) {
            try {
                $service->record($order, $this->payload($override), $this->admin());
                $this->fail("Expected a validation error for: {$label}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), $label);
            }
        }

        $this->assertSame(0, QcInspection::query()->count());
    }

    public function test_the_product_line_must_belong_to_the_order_and_a_cancelled_order_is_refused(): void
    {
        $order = $this->placeOrder()->load('items');
        $other = $this->placeOrder()->load('items');
        $service = app(QcService::class);

        $ok = $service->record($order, $this->payload(['order_item_id' => (string) $order->items->first()->id]), $this->admin());
        $this->assertSame($order->items->first()->id, $ok->order_item_id);

        try {
            $service->record($order, $this->payload(['order_item_id' => (string) $other->items->first()->id]), $this->admin());
            $this->fail('A line from another order must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order_item_id', $e->errors());
        }

        $order->forceFill(['status' => Order::STATUS_CANCELLED])->save();
        $this->expectException(ValidationException::class);
        $service->record($order->fresh(), $this->payload(), $this->admin());
    }

    public function test_remarks_are_encrypted_at_rest(): void
    {
        $inspection = app(QcService::class)->record($this->placeOrder(), $this->payload(['remarks' => 'Unique-remark-xyz']), $this->admin());

        $raw = \Illuminate\Support\Facades\DB::table('qc_inspections')->where('id', $inspection->id)->value('remarks');

        $this->assertStringNotContainsString('Unique-remark-xyz', (string) $raw);
        $this->assertSame('Unique-remark-xyz', $inspection->fresh()->remarks);
    }

    public function test_the_two_step_form_records_an_inspection(): void
    {
        $order = $this->placeOrder();
        $this->actingAs($this->staff(['qc']));

        $this->get(route('admin.qc.create'))->assertOk()->assertSee($order->order_number);
        $this->get(route('admin.qc.create', ['order' => $order->id]))->assertOk()->assertSee('Save inspection');

        $this->post(route('admin.qc.store'), $this->payload(['order' => $order->id]))->assertSessionHasNoErrors();

        $inspection = QcInspection::query()->firstOrFail();
        $this->get(route('admin.qc.show', $inspection))->assertOk()->assertSee($order->order_number);
        $this->get(route('admin.qc.index'))->assertOk()->assertSee($order->order_number);
        $this->get(route('admin.qc.index', ['result' => 'failed']))->assertOk()->assertDontSee($order->order_number);
    }

    public function test_inspections_cannot_be_edited_or_deleted_over_http(): void
    {
        $inspection = app(QcService::class)->record($this->placeOrder(), $this->payload(), $this->admin());
        $this->actingAs($this->staff(['qc']));

        $this->put('/admin/qc/'.$inspection->id, ['result' => 'failed'])->assertStatus(405);
        $this->delete('/admin/qc/'.$inspection->id)->assertStatus(405);
        $this->assertSame('passed', $inspection->fresh()->result);
    }

    public function test_only_users_with_the_qc_permission_can_use_it(): void
    {
        $order = $this->placeOrder();
        $inspection = app(QcService::class)->record($order, $this->payload(), $this->admin());

        foreach ([$this->staff(['orders', 'production', 'suppliers', 'accounts']), $this->customer()] as $user) {
            $this->actingAs($user);
            $this->get(route('admin.qc.index'))->assertForbidden();
            $this->get(route('admin.qc.show', $inspection))->assertForbidden();
            $this->post(route('admin.qc.store'), $this->payload(['order' => $order->id]))->assertForbidden();
        }

        $this->assertSame(1, QcInspection::query()->count());
    }
}

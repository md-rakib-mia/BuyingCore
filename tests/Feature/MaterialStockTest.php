<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\MaterialMovement;
use App\Services\MaterialService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MaterialStockTest extends TestCase
{
    private function mat(array $o = []): Material
    {
        return app(MaterialService::class)->create(array_merge(['code' => 'FAB-001', 'name' => 'Cotton jersey', 'category' => 'fabric', 'unit' => 'kg', 'reorder_level' => '10'], $o), $this->admin());
    }

    private function svc(): MaterialService
    {
        return app(MaterialService::class);
    }

    private function rejects(callable $fn, string $key): void
    {
        try {
            $fn();
            $this->fail("Expected an error on {$key}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_quantities_are_exact_thousandths(): void
    {
        $m = $this->mat();
        $this->svc()->receive($m, ['quantity' => '12.345'], $this->admin());
        $this->svc()->receive($m, ['quantity' => '0.1'], $this->admin());
        $this->svc()->receive($m, ['quantity' => '0.2'], $this->admin());
        $m->refresh();
        $this->assertSame(12645, $m->on_hand_milli);          // 12.345 + 0.1 + 0.2, no float drift
        $this->assertSame('12.645', Material::plain($m->on_hand_milli));
        $this->assertSame('1,000.005', Material::format(1000005));
        $this->assertSame('-0.500', Material::format(-500));
        $this->assertTrue($this->svc()->isConsistent($m));
    }

    public function test_issue_reduces_stock_and_cannot_go_below_zero(): void
    {
        $m = $this->mat();
        $this->svc()->receive($m, ['quantity' => '50'], $this->admin());
        $this->svc()->issue($m, ['quantity' => '20.5', 'order_id' => $this->placeOrder()->id], $this->admin());
        $this->assertSame(29500, $m->fresh()->on_hand_milli);

        $this->rejects(fn () => $this->svc()->issue($m, ['quantity' => '29.501'], $this->admin()), 'quantity');
        $this->assertSame(29500, $m->fresh()->on_hand_milli);   // refused issue changes nothing
        $this->svc()->issue($m, ['quantity' => '29.5'], $this->admin());   // exactly the rest is allowed
        $this->assertSame(0, $m->fresh()->on_hand_milli);
        $this->assertSame(3, MaterialMovement::query()->where('material_id', $m->id)->count());
        $this->assertTrue($this->svc()->isConsistent($m));
    }

    public function test_invalid_quantities_are_rejected(): void
    {
        $m = $this->mat();
        foreach (['0', '0.000', '-1', 'abc', '', '1.2345', '1,5', '1e3', '1000000', ' ', '.5'] as $bad) {
            $this->rejects(fn () => $this->svc()->receive($m, ['quantity' => $bad], $this->admin()), 'quantity');
        }
        $this->assertSame(0, MaterialMovement::query()->count());
        $this->svc()->receive($m, ['quantity' => '999999.999'], $this->admin());   // the maximum
        $this->assertSame(999999999, $m->fresh()->on_hand_milli);
    }

    public function test_dates_and_references_are_validated(): void
    {
        $m = $this->mat();
        $this->rejects(fn () => $this->svc()->receive($m, ['quantity' => '1', 'moved_on' => today()->addDay()->toDateString()], $this->admin()), 'moved_on');
        $this->rejects(fn () => $this->svc()->receive($m, ['quantity' => '1', 'moved_on' => 'nonsense'], $this->admin()), 'moved_on');
        $this->rejects(fn () => $this->svc()->receive($m, ['quantity' => '1', 'purchase_order_id' => 99999], $this->admin()), 'purchase_order_id');
        $this->rejects(fn () => $this->svc()->receive($m, ['quantity' => '1', 'order_id' => $this->placeOrder()->id], $this->admin()), 'order_id');
        $this->svc()->receive($m, ['quantity' => '5'], $this->admin());
        $this->rejects(fn () => $this->svc()->issue($m, ['quantity' => '1', 'order_id' => 99999], $this->admin()), 'order_id');
        $cancelled = $this->placeOrder();
        $cancelled->forceFill(['status' => \App\Models\Order::STATUS_CANCELLED])->save();
        $this->rejects(fn () => $this->svc()->issue($m, ['quantity' => '1', 'order_id' => $cancelled->id], $this->admin()), 'order_id');
    }

    public function test_adjustments_need_a_reason_and_a_direction(): void
    {
        $m = $this->mat();
        $this->svc()->receive($m, ['quantity' => '10'], $this->admin());
        $this->rejects(fn () => $this->svc()->adjust($m, ['quantity' => '1', 'direction' => 'add', 'note' => ' '], $this->admin()), 'note');
        $this->rejects(fn () => $this->svc()->adjust($m, ['quantity' => '1', 'direction' => 'sideways', 'note' => 'x'], $this->admin()), 'direction');
        $this->rejects(fn () => $this->svc()->adjust($m, ['quantity' => '10.001', 'direction' => 'remove', 'note' => 'count'], $this->admin()), 'quantity');
        $this->svc()->adjust($m, ['quantity' => '2.5', 'direction' => 'remove', 'note' => 'Stock count'], $this->admin());
        $this->assertSame(7500, $m->fresh()->on_hand_milli);
        $this->assertTrue($this->svc()->isConsistent($m));
    }

    public function test_master_data_rules(): void
    {
        $m = $this->mat();
        $this->rejects(fn () => $this->mat(['code' => 'fab-001']), 'code');        // codes are upper-cased, so this is a duplicate
        $this->rejects(fn () => $this->mat(['code' => 'X']), 'code');
        $this->rejects(fn () => $this->mat(['code' => 'A B']), 'code');
        $this->rejects(fn () => $this->mat(['code' => 'OK-1', 'name' => ' ']), 'name');
        $this->rejects(fn () => $this->mat(['code' => 'OK-2', 'category' => 'toys']), 'category');
        $this->rejects(fn () => $this->mat(['code' => 'OK-3', 'unit' => 'lightyear']), 'unit');
        $this->rejects(fn () => $this->mat(['code' => 'OK-4', 'reorder_level' => '-1']), 'reorder_level');
        $this->assertSame('FAB-002', $this->mat(['code' => 'fab-002'])->code);

        $this->svc()->receive($m, ['quantity' => '1'], $this->admin());
        $this->rejects(fn () => $this->svc()->update($m, ['code' => 'FAB-001', 'name' => 'Cotton jersey', 'category' => 'fabric', 'unit' => 'm'], $this->admin()), 'unit');
        $this->svc()->update($m, ['code' => 'FAB-001', 'name' => 'Renamed', 'category' => 'fabric', 'unit' => 'kg', 'reorder_level' => '3'], $this->admin());
        $this->assertSame(3000, $m->fresh()->reorder_level_milli);
    }

    public function test_inactive_material_takes_no_movements_and_low_stock_flag(): void
    {
        $m = $this->mat(['reorder_level' => '10']);
        $this->svc()->receive($m, ['quantity' => '10'], $this->admin());
        $this->assertTrue($m->fresh()->isLow());      // at the level counts as low
        $this->svc()->receive($m, ['quantity' => '0.001'], $this->admin());
        $this->assertFalse($m->fresh()->isLow());
        $this->svc()->setActive($m, false, $this->admin());
        $this->rejects(fn () => $this->svc()->receive($m->fresh(), ['quantity' => '1'], $this->admin()), 'material');
    }

    public function test_pages_and_permissions(): void
    {
        $staff = $this->staff(['suppliers']);
        $this->actingAs($staff)->post(route('admin.materials.store'), ['code' => 'trm-9', 'name' => 'Zipper', 'category' => 'trims', 'unit' => 'pcs', 'reorder_level' => '5'])->assertSessionHasNoErrors();
        $m = Material::query()->where('code', 'TRM-9')->firstOrFail();

        $this->actingAs($staff)->post(route('admin.materials.receive', $m), ['quantity' => '100.5'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post(route('admin.materials.issue', $m), ['quantity' => '1000'])->assertSessionHasErrors('quantity');
        $this->actingAs($staff)->get(route('admin.materials.index'))->assertOk()->assertSee('Zipper');
        $this->actingAs($staff)->get(route('admin.materials.index', ['low' => '1', 'q' => '%']))->assertOk();
        $this->actingAs($staff)->get(route('admin.materials.show', $m))->assertOk()->assertSee('100.500');
        $this->actingAs($staff)->get(route('admin.materials.create'))->assertOk();
        $this->actingAs($staff)->get(route('admin.materials.edit', $m))->assertOk();

        $other = $this->staff(['orders']);
        $this->actingAs($other)->get(route('admin.materials.index'))->assertForbidden();
        $this->actingAs($other)->post(route('admin.materials.receive', $m), ['quantity' => '1'])->assertForbidden();
        $this->actingAs($this->customer())->get(route('admin.materials.index'))->assertForbidden();
        $this->assertSame(100500, $m->fresh()->on_hand_milli);
    }
}

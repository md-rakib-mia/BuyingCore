<?php

namespace Tests\Feature;

use App\Models\FactoryCertificate;
use App\Models\Supplier;
use App\Services\FactoryAssignmentService;
use App\Services\FactoryComplianceService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FactoryComplianceTest extends TestCase
{
    private function cert(array $o = []): array
    {
        return array_merge(['type' => 'BSCI', 'reference' => 'B-100', 'issued_on' => today()->subYear()->toDateString(), 'expires_on' => today()->addYear()->toDateString(), 'notes' => null], $o);
    }

    private function bad(Supplier $f, array $o, string $key): void
    {
        try {
            app(FactoryComplianceService::class)->addCertificate($f, $this->cert($o), $this->admin());
            $this->fail("Expected error on {$key}");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }

    public function test_certificate_status_boundaries(): void
    {
        $mk = fn (int $days) => (new FactoryCertificate)->forceFill(['expires_on' => today()->addDays($days)]);
        $this->assertSame('expired', $mk(-1)->status());
        $this->assertSame('expiring', $mk(0)->status());   // valid through its expiry date
        $this->assertSame('expiring', $mk(30)->status());
        $this->assertSame('valid', $mk(31)->status());
    }

    public function test_adding_and_removing_a_certificate_is_audited(): void
    {
        $f = Supplier::factory()->factory()->create();
        $svc = app(FactoryComplianceService::class);
        $c = $svc->addCertificate($f, $this->cert(), $this->admin());

        $this->assertDatabaseHas('activity_logs', ['action' => 'factory.certificate_added']);
        $this->assertSame('valid', $svc->complianceStatus($f->fresh()));

        $svc->removeCertificate($f, $c, $this->admin());
        $this->assertDatabaseHas('activity_logs', ['action' => 'factory.certificate_removed']);
        $this->assertSame('none', $svc->complianceStatus($f->fresh()));
    }

    public function test_invalid_certificates_are_rejected(): void
    {
        $f = Supplier::factory()->factory()->create();
        $this->bad($f, ['type' => ''], 'type');
        $this->bad($f, ['reference' => ' '], 'reference');
        $this->bad($f, ['expires_on' => ''], 'expires_on');
        $this->bad($f, ['expires_on' => 'nonsense'], 'expires_on');
        $this->bad($f, ['expires_on' => today()->subYear()->subDay()->toDateString()], 'expires_on');  // before issue date
        $this->bad($f, ['issued_on' => today()->subMonth()->toDateString(), 'expires_on' => today()->subMonth()->toDateString()], 'expires_on');   // same day
        $this->bad($f, ['issued_on' => today()->addDay()->toDateString()], 'issued_on');
        $this->bad($f, ['expires_on' => '2300-01-01'], 'expires_on');
        app(FactoryComplianceService::class)->addCertificate($f, $this->cert(), $this->admin());
        $this->bad($f, [], 'reference');   // duplicate type + number
    }

    public function test_material_suppliers_cannot_hold_certificates_or_capacity(): void
    {
        $m = Supplier::factory()->create();
        $this->bad($m, [], 'supplier');
        $this->expectException(ValidationException::class);
        app(FactoryComplianceService::class)->updateCapacity($m, ['daily_capacity_pcs' => '100'], $this->admin());
    }

    public function test_certificate_limit_per_factory(): void
    {
        $f = Supplier::factory()->factory()->create();
        for ($i = 0; $i < FactoryComplianceService::MAX_CERTIFICATES; $i++) {
            app(FactoryComplianceService::class)->addCertificate($f, $this->cert(['reference' => "R{$i}"]), $this->admin());
        }
        $this->bad($f, ['reference' => 'one-more'], 'type');
    }

    public function test_capacity_validation_and_clearing(): void
    {
        $f = Supplier::factory()->factory()->create();
        $svc = app(FactoryComplianceService::class);
        $svc->updateCapacity($f, ['lines_count' => '4', 'workers_count' => '120', 'daily_capacity_pcs' => '1500'], $this->admin());
        $f->refresh();
        $this->assertSame([4, 120, 1500], [$f->lines_count, $f->workers_count, $f->daily_capacity_pcs]);

        foreach (['0', '-3', 'abc', '1.5', '99999999999'] as $bad) {
            try {
                $svc->updateCapacity($f, ['daily_capacity_pcs' => $bad], $this->admin());
                $this->fail("accepted {$bad}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('daily_capacity_pcs', $e->errors());
            }
        }
        $this->assertSame(1500, $f->fresh()->daily_capacity_pcs);   // failed saves change nothing

        $svc->updateCapacity($f, [], $this->admin());
        $this->assertNull($f->fresh()->daily_capacity_pcs);
    }

    public function test_assignment_warns_but_never_blocks(): void
    {
        $f = Supplier::factory()->factory()->create(['daily_capacity_pcs' => 10]);
        $order = $this->placeOrder(null, null, 100);
        $order->forceFill(['requested_date' => today()->addDays(3)])->save();

        $assign = app(FactoryAssignmentService::class);
        $assign->assign($order, $f->id, $this->admin());
        $this->assertSame($f->id, $order->fresh()->factory_id);   // assigned despite problems

        $w = implode(' ', $assign->warnings($order->fresh()));
        $this->assertStringContainsString('no compliance certificate', $w);
        $this->assertStringContainsString('need about 10 days', $w);
        $this->assertStringContainsString('3 days remain', $w);

        app(FactoryComplianceService::class)->addCertificate($f, $this->cert(), $this->admin());
        $f->update(['name' => $f->name]);
        $order->forceFill(['requested_date' => today()->addDays(10)])->save();
        $this->assertSame([], $assign->warnings($order->fresh()));   // 10 days needed, 10 available, valid certificate
    }

    public function test_expired_and_expiring_certificates_warn(): void
    {
        $f = Supplier::factory()->factory()->create();
        $order = $this->placeOrder();
        $svc = app(FactoryComplianceService::class);

        $svc->addCertificate($f, $this->cert(['expires_on' => today()->subDay()->toDateString(), 'issued_on' => today()->subYear()->toDateString()]), $this->admin());
        $this->assertStringContainsString('expired', implode(' ', $svc->warningsFor($f->fresh(), $order)));

        $svc->addCertificate($f, $this->cert(['reference' => 'B-2', 'expires_on' => today()->addDays(10)->toDateString()]), $this->admin());
        $this->assertStringContainsString('expire within', implode(' ', $svc->warningsFor($f->fresh(), $order)));

        $svc->addCertificate($f, $this->cert(['reference' => 'B-3']), $this->admin());
        $this->assertSame([], $svc->warningsFor($f->fresh(), $order));
    }

    public function test_pages_and_permissions(): void
    {
        $f = Supplier::factory()->factory()->create();
        $staff = $this->staff(['suppliers']);

        $this->actingAs($staff)->post(route('admin.suppliers.certificates.add', $f), $this->cert())->assertSessionHasNoErrors()->assertRedirect();
        $this->actingAs($staff)->post(route('admin.suppliers.capacity', $f), ['daily_capacity_pcs' => '900'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->get(route('admin.suppliers.show', $f))->assertOk()->assertSee('Compliance certificates')->assertSee('B-100')->assertSee('Certificates valid');

        $cert = $f->certificates()->first();
        $other = Supplier::factory()->factory()->create();
        $this->actingAs($staff)->delete(route('admin.suppliers.certificates.remove', [$other, $cert]))->assertSessionHasErrors('certificate');
        $this->assertDatabaseHas('factory_certificates', ['id' => $cert->id]);

        $nobody = $this->staff(['orders']);
        $this->actingAs($nobody)->post(route('admin.suppliers.certificates.add', $f), $this->cert(['reference' => 'X']))->assertForbidden();
        $this->actingAs($nobody)->post(route('admin.suppliers.capacity', $f), [])->assertForbidden();
        $this->actingAs($nobody)->delete(route('admin.suppliers.certificates.remove', [$f, $cert]))->assertForbidden();

        $this->actingAs($staff)->delete(route('admin.suppliers.certificates.remove', [$f, $cert]))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('factory_certificates', ['id' => $cert->id]);
    }

    public function test_material_supplier_page_has_no_factory_sections(): void
    {
        $m = Supplier::factory()->create();
        $this->actingAs($this->admin())->get(route('admin.suppliers.show', $m))->assertOk()->assertDontSee('Compliance certificates');
    }

    public function test_order_page_flashes_the_warning_after_assigning(): void
    {
        $f = Supplier::factory()->factory()->create();
        $order = $this->placeOrder();
        $this->actingAs($this->admin())->post(route('admin.orders.factory', $order), ['factory_id' => $f->id])
            ->assertSessionHas('success')->assertSessionHas('warning');
    }
}

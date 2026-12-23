<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class ExportTest extends TestCase
{
    private function csv(string $url): string
    {
        $response = $this->get($url)->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        return $response->streamedContent();
    }

    public function test_the_order_export_has_a_utf8_bom_and_the_expected_header(): void
    {
        $this->placeOrder();
        $this->actingAs($this->owner());

        $body = $this->csv(route('admin.orders.export'));

        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('Order #', $body);
        $this->assertStringContainsString(sprintf('BC-%d-00001', now()->year), $body);
    }

    public function test_exports_never_contain_phone_numbers_or_addresses(): void
    {
        $customer = $this->customer(['phone' => '01712345678']);
        $order = $this->placeOrder($customer);
        $this->actingAs($this->owner());

        $bodies = [$this->csv(route('admin.orders.export'))];
        foreach (['orders', 'production', 'deliveries', 'invoices', 'payments', 'customers', 'sales'] as $type) {
            $bodies[] = $this->csv(route('admin.reports.show', ['type' => $type, 'format' => 'csv']));
        }

        foreach ($bodies as $body) {
            $this->assertStringNotContainsString('1712345678', $body);
            $this->assertStringNotContainsString($order->delivery_address, $body);
        }
    }

    public function test_a_customer_name_that_looks_like_a_formula_is_neutralised_in_the_export(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);
        $order->forceFill(['customer_name' => '=HYPERLINK("http://evil.example","click")'])->save();

        $this->actingAs($this->owner());
        $body = $this->csv(route('admin.orders.export'));

        $this->assertStringContainsString("'=HYPERLINK", $body);
        $this->assertStringNotContainsString(',=HYPERLINK', $body);
        $this->assertStringNotContainsString('"=HYPERLINK', $body);
    }

    public function test_staff_without_the_reports_permission_cannot_download_reports(): void
    {
        $this->actingAs($this->staff(['orders']));

        $this->get(route('admin.reports.show', ['type' => 'orders', 'format' => 'csv']))->assertForbidden();
    }

    public function test_staff_without_the_orders_permission_cannot_export_orders(): void
    {
        $this->actingAs($this->staff(['production']));

        $this->get(route('admin.orders.export'))->assertForbidden();
    }

    public function test_an_unknown_report_type_is_a_404(): void
    {
        $this->actingAs($this->owner());

        $this->get(route('admin.reports.show', 'not-a-report'))->assertNotFound();
    }

    public function test_a_customer_cannot_reach_exports(): void
    {
        $this->actingAs($this->customer());

        $this->get(route('admin.orders.export'))->assertForbidden();
    }
}

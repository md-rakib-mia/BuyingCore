<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\ProductionEntry;
use App\Services\DeliveryService;
use App\Services\InvoiceService;
use App\Services\ProductionService;
use Tests\TestCase;

/**
 * What the printed documents say. PDFs are checked for being real PDF files in PageRenderTest.
 */
class DocumentsTest extends TestCase
{
    private function scenario(): array
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer, $this->product(['unit_price' => '3500.00', 'name' => 'Premium Shirt']), 100)->load('items');
        $admin = $this->admin();

        app(ProductionService::class)->create($order, [
            'order_item_id' => $order->items->first()->id,
            'produced_quantity' => 100,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $admin);

        $deliveries = app(DeliveryService::class);
        $delivery = $deliveries->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 100]],
            'courier' => 'Steadfast',
        ], $admin);
        $deliveries->updateStatus($delivery, Delivery::STATUS_IN_TRANSIT, $admin);
        $delivery = $deliveries->updateStatus($delivery->fresh(), Delivery::STATUS_DELIVERED, $admin);

        $invoices = app(InvoiceService::class);
        $invoice = $invoices->issue($invoices->createDraft($order->fresh(), [], $admin), $admin);

        return [$customer, $order, $delivery, $invoice, $admin];
    }

    public function test_the_invoice_shows_number_totals_and_the_amount_in_words(): void
    {
        [, , , $invoice, $admin] = $this->scenario();

        $html = $this->actingAs($admin)->get(route('admin.invoices.print', $invoice))->assertOk()->getContent();

        $this->assertStringContainsString($invoice->invoice_number, $html);
        $this->assertStringContainsString('350,000.00', $html);
        $this->assertStringContainsString('Amount in words', $html);
        $this->assertStringContainsStringIgnoringCase('three hundred fifty thousand', $html);
        $this->assertStringContainsString('BuyingCore', $html);
    }

    public function test_the_challan_lists_the_goods_and_number(): void
    {
        [, , $delivery, , $admin] = $this->scenario();

        $html = $this->actingAs($admin)->get(route('admin.deliveries.challan', $delivery))->assertOk()->getContent();

        $this->assertStringContainsString($delivery->challan_number, $html);
        $this->assertStringContainsString('Premium Shirt', $html);
        $this->assertStringContainsString('Steadfast', $html);
    }

    public function test_the_order_slip_shows_the_order_number_and_quantities(): void
    {
        [$customer, $order] = $this->scenario();

        $html = $this->actingAs($customer)
            ->get(route('customer.orders.slip', ['orderNumber' => $order->order_number]))
            ->assertOk()->getContent();

        $this->assertStringContainsString($order->order_number, $html);
        $this->assertStringContainsString('Premium Shirt', $html);
        $this->assertStringContainsString('100', $html);
    }

    public function test_another_customer_cannot_open_the_slip_invoice_or_challan(): void
    {
        [, $order, $delivery, $invoice] = $this->scenario();
        $intruder = $this->customer();
        $this->actingAs($intruder);

        $this->get(route('customer.orders.slip', ['orderNumber' => $order->order_number]))->assertNotFound();
        $this->get(route('customer.orders.slip.pdf', ['orderNumber' => $order->order_number]))->assertNotFound();
        $this->get(route('customer.invoices.show', ['invoiceNumber' => $invoice->invoice_number]))->assertNotFound();
        $this->get(route('customer.invoices.pdf', ['invoiceNumber' => $invoice->invoice_number]))->assertNotFound();
        $this->get(route('customer.deliveries.challan', ['challanNumber' => $delivery->challan_number]))->assertNotFound();
    }

    public function test_pdf_documents_use_bdt_text_because_the_pdf_font_has_no_taka_sign(): void
    {
        [, , , $invoice, $admin] = $this->scenario();

        $this->actingAs($admin);
        $html = view('documents.invoice', app(\App\Services\DocumentService::class)->invoice($invoice, true))->render();

        $this->assertStringContainsString('BDT', $html);
        $this->assertStringNotContainsString('৳', $html);
    }

    public function test_html_documents_show_the_taka_sign(): void
    {
        [, , , $invoice, $admin] = $this->scenario();

        $html = $this->actingAs($admin)->get(route('admin.invoices.print', $invoice))->getContent();

        $this->assertStringContainsString('৳', $html);
    }
}

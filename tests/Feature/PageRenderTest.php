<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\FollowUpTask;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Services\DeliveryService;
use App\Services\InvoiceService;
use App\Services\MessageService;
use App\Services\ProductionService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Smoke test: every page a role can reach must render without an exception, with real data
 * behind it. This is the quickest way to catch a view that references a missing variable,
 * relation or route, so it is deliberately broad rather than deep.
 */
class PageRenderTest extends TestCase
{
    private User $customer;
    private User $owner;
    private Order $order;
    private Delivery $delivery;
    private Invoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->customer = $this->customer();
        $this->owner = $this->owner();
        $this->order = $this->placeOrder($this->customer, $this->product(['unit_price' => '3500.00']), 120)->load('items');

        app(ProductionService::class)->create($this->order, [
            'order_item_id' => $this->order->items->first()->id,
            'produced_quantity' => 120,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $this->owner);

        $deliveries = app(DeliveryService::class);
        $this->delivery = $deliveries->create($this->order, [
            'items' => [['order_item_id' => $this->order->items->first()->id, 'quantity' => 120]],
            'courier' => 'Own Delivery',
            'tracking_code' => 'TRK-1001',
        ], $this->owner);
        $deliveries->updateStatus($this->delivery, Delivery::STATUS_IN_TRANSIT, $this->owner);
        $this->delivery = $deliveries->updateStatus($this->delivery->fresh(), Delivery::STATUS_DELIVERED, $this->owner);

        $invoices = app(InvoiceService::class);
        $draft = $invoices->createDraft($this->order->fresh(), [], $this->owner);
        $this->invoice = $invoices->issue($draft, $this->owner);
        $invoices->recordPayment($this->invoice, ['amount' => '1000.00', 'method' => 'cash'], $this->owner);

        $messages = app(MessageService::class);
        $messages->sendFromCustomer($this->customer, 'Hello, when will it ship?');
        $messages->replyAsStaff($this->customer, $this->owner, 'Next week.');

        FollowUpTask::query()->create([
            'order_id' => $this->order->id,
            'title' => 'Call the buyer',
            'status' => FollowUpTask::STATUS_OPEN,
            'due_date' => now()->subDay()->toDateString(),
        ]);
    }

    // ----- Public and guest pages -----

    public function test_public_pages_render_for_guests(): void
    {
        $product = $this->product();

        foreach ([
            route('home'),
            route('catalog.index'),
            route('catalog.index', ['q' => 'shirt', 'sort' => 'price_asc']),
            route('catalog.show', $product->slug),
            route('tracking.show'),
            route('tracking.show', ['code' => 'TRK-1001']),
            route('tracking.show', ['code' => $this->order->order_number]),
            route('tracking.show', ['code' => 'DOES-NOT-EXIST']),
            route('terms'),
            route('login'),
            route('register'),
            route('password.request'),
            route('password.reset', ['token' => 'abc', 'email' => 'a@example.com']),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_verification_page_renders_for_the_account_in_the_session(): void
    {
        $unverified = User::factory()->unverified()->create();

        $this->withSession(['otp.pending' => ['user_id' => $unverified->id, 'purpose' => 'registration']])
            ->get(route('verification.notice'))
            ->assertOk();
    }

    public function test_friendly_error_pages_render_without_a_session(): void
    {
        foreach (['403', '404', '419', '429', '500', '503'] as $code) {
            $html = view('errors.'.$code)->render();

            $this->assertStringContainsString('BuyingCore', $html, "errors.{$code}");
        }

        $this->get('/this-page-does-not-exist')->assertNotFound();
    }

    // ----- Customer area -----

    public function test_every_customer_page_renders(): void
    {
        $this->actingAs($this->customer);
        $number = $this->order->order_number;

        foreach ([
            route('customer.dashboard'),
            route('customer.orders.index'),
            route('customer.orders.create'),
            route('customer.orders.show', ['orderNumber' => $number]),
            route('customer.orders.slip', ['orderNumber' => $number]),
            route('customer.invoices.index'),
            route('customer.invoices.show', ['invoiceNumber' => $this->invoice->invoice_number]),
            route('customer.messages.index'),
            route('customer.messages.poll'),
            route('customer.notifications.index'),
            route('customer.profile.edit'),
            route('password.force'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_customer_pdfs_are_real_pdf_files(): void
    {
        $this->actingAs($this->customer);

        foreach ([
            route('customer.orders.slip.pdf', ['orderNumber' => $this->order->order_number]),
            route('customer.invoices.pdf', ['invoiceNumber' => $this->invoice->invoice_number]),
            route('customer.deliveries.challan', ['challanNumber' => $this->delivery->challan_number]),
        ] as $url) {
            $response = $this->get($url)->assertOk();

            $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_the_order_page_shows_the_exact_moq_message_text_source(): void
    {
        $this->actingAs($this->customer)
            ->get(route('customer.orders.create'))
            ->assertOk()
            ->assertSee('Minimum order quantity is 100 pieces. Please order at least 100 pieces to continue.', false);
    }

    // ----- Admin area -----

    public function test_every_admin_page_renders_for_the_owner(): void
    {
        $this->actingAs($this->owner);
        $product = $this->order->items->first()->product;

        foreach ([
            route('admin.dashboard'),
            route('admin.orders.index'),
            route('admin.orders.index', ['status' => 'delivered', 'q' => 'BC']),
            route('admin.orders.show', $this->order),
            route('admin.orders.edit', $this->order),
            route('admin.orders.slip', $this->order),
            route('admin.production.index'),
            route('admin.production.show', $this->order),
            route('admin.deliveries.index'),
            route('admin.deliveries.show', $this->delivery),
            route('admin.deliveries.edit', $this->delivery),
            route('admin.deliveries.challan', $this->delivery),
            route('admin.invoices.index'),
            route('admin.invoices.show', $this->invoice),
            route('admin.invoices.print', $this->invoice),
            route('admin.followups.index'),
            route('admin.customers.index'),
            route('admin.customers.show', $this->customer),
            route('admin.products.index'),
            route('admin.products.create'),
            route('admin.products.edit', $product),
            route('admin.categories.index'),
            route('admin.categories.create'),
            route('admin.categories.edit', $product->category_id),
            route('admin.messages.index'),
            route('admin.messages.show', $this->customer),
            route('admin.messages.poll', $this->customer),
            route('admin.reports.index'),
            route('admin.audit.index'),
            route('admin.settings.edit'),
            route('admin.staff.index'),
            route('admin.staff.create'),
            route('admin.staff.show', $this->admin()),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_delivery_and_invoice_create_pages_render(): void
    {
        // Fully produced but not yet shipped.
        $toShip = $this->placeOrder($this->customer, $this->product(), 100)->load('items');
        app(ProductionService::class)->create($toShip, [
            'order_item_id' => $toShip->items->first()->id,
            'produced_quantity' => 100,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $this->owner);

        // Delivered but not yet invoiced.
        $toBill = $this->orderWithUninvoicedDelivery();

        $this->actingAs($this->owner);
        $this->get(route('admin.deliveries.create', $toShip))->assertOk();
        $this->get(route('admin.invoices.create', $toBill))->assertOk();
    }

    public function test_every_report_type_renders(): void
    {
        $this->actingAs($this->owner);

        foreach (['orders', 'production', 'deliveries', 'invoices', 'payments', 'customers', 'sales'] as $type) {
            $this->get(route('admin.reports.show', $type))->assertOk();
        }
    }

    public function test_admin_pdfs_are_real_pdf_files(): void
    {
        $this->actingAs($this->owner);

        foreach ([
            route('admin.orders.slip.pdf', $this->order),
            route('admin.deliveries.challan.pdf', $this->delivery),
            route('admin.invoices.pdf', $this->invoice),
        ] as $url) {
            $response = $this->get($url)->assertOk();

            $this->assertStringStartsWith('%PDF', $response->getContent());
        }
    }

    public function test_a_draft_invoice_edit_page_renders(): void
    {
        $order = $this->orderWithUninvoicedDelivery();
        $draft = app(InvoiceService::class)->createDraft($order, [], $this->owner);

        $this->actingAs($this->owner)
            ->get(route('admin.invoices.edit', $draft))
            ->assertOk();
    }

    /** Builds a third delivered order whose goods have not been invoiced yet. */
    private function orderWithUninvoicedDelivery(): Order
    {
        $order = $this->placeOrder($this->customer, $this->product(['unit_price' => '500.00']), 100)->load('items');

        app(ProductionService::class)->create($order, [
            'order_item_id' => $order->items->first()->id,
            'produced_quantity' => 100,
            'status' => ProductionEntry::STATUS_COMPLETED,
        ], $this->owner);

        $deliveries = app(DeliveryService::class);
        $delivery = $deliveries->create($order, [
            'items' => [['order_item_id' => $order->items->first()->id, 'quantity' => 100]],
            'courier' => 'Own Delivery',
        ], $this->owner);
        $deliveries->updateStatus($delivery, Delivery::STATUS_IN_TRANSIT, $this->owner);
        $deliveries->updateStatus($delivery->fresh(), Delivery::STATUS_DELIVERED, $this->owner);

        return $order->fresh();
    }
}

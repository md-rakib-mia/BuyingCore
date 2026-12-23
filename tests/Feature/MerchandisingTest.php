<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Costing;
use App\Models\Enquiry;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Sample;
use App\Models\Style;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CostingService;
use App\Services\EnquiryService;
use App\Services\FactoryAssignmentService;
use App\Services\QuotationService;
use App\Services\SampleService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Enquiry -> style -> cost sheet -> quotation -> sample -> order, plus factory assignment,
 * the buyer portal, customer isolation and permissions.
 */
class MerchandisingTest extends TestCase
{
    private function styleRow(array $override = []): array
    {
        return array_merge([
            'name' => 'Basic polo',
            'garment_type' => 'polo',
            'fabric' => '220 GSM pique',
            'colors' => 'Navy, White',
            'size_range' => 'S-XL',
            'quantity' => '500',
            'target_price' => '190.00',
        ], $override);
    }

    private function enquiry(?User $customer = null, ?array $styles = null, string $source = Enquiry::SOURCE_PORTAL): Enquiry
    {
        $customer ??= $this->customer();

        return app(EnquiryService::class)->create($customer, [
            'title' => 'Summer polo programme',
            'description' => 'Need a price and a fit sample.',
            'target_date' => today()->addDays(90)->toDateString(),
            'styles' => $styles ?? [$this->styleRow()],
        ], $customer, $source);
    }

    private function costItems(): array
    {
        return [
            ['category' => 'fabric', 'description' => 'Pique fabric', 'cost_per_piece' => '120.00'],
            ['category' => 'cm', 'description' => 'Cutting and making', 'cost_per_piece' => '35.50'],
            ['category' => 'trims', 'description' => 'Buttons and labels', 'cost_per_piece' => '4.25'],
        ];
    }

    /** cost 159.75 + 12.5% (19.96875 -> 19.97) = 179.72 */
    private function cost(Style $style, ?Supplier $factory = null, string $margin = '12.5'): Costing
    {
        return app(CostingService::class)->save($style, [
            'supplier_id' => $factory?->id,
            'margin_percent' => $margin,
            'items' => $this->costItems(),
        ], $this->admin());
    }

    private function quote(Enquiry $enquiry, array $items = null): Quotation
    {
        $enquiry->load('styles');

        return app(QuotationService::class)->createDraft($enquiry, [
            'valid_until' => today()->addDays(14)->toDateString(),
            'notes' => 'Prices are ex-factory.',
            'items' => $items ?? $enquiry->styles->map(fn ($s) => ['style_id' => $s->id])->all(),
        ], $this->admin());
    }

    /** An enquiry with one costed style and a SENT quotation. */
    private function sent(?User $customer = null, ?Supplier $factory = null, string $quantity = '500'): Quotation
    {
        $enquiry = $this->enquiry($customer, [$this->styleRow(['quantity' => $quantity])]);
        $this->cost($enquiry->styles()->first(), $factory);
        $quotation = $this->quote($enquiry);

        return app(QuotationService::class)->send($quotation, $this->admin());
    }

    private function accepted(?User $customer = null, ?Supplier $factory = null, string $quantity = '500'): Quotation
    {
        $sent = $this->sent($customer, $factory, $quantity);

        return app(QuotationService::class)->decide($sent, 'accepted', 'customer', null, $sent->customer);
    }

    private function convertData(): array
    {
        return [
            'delivery_address' => 'Plot 5, Gazipur, Dhaka',
            'contact_number' => '01712345678',
            'requested_date' => today()->addDays(60)->toDateString(),
        ];
    }

    // ----- Enquiries -----

    public function test_a_buyer_enquiry_gets_a_number_styles_and_the_new_status(): void
    {
        $customer = $this->customer();
        $enquiry = $this->enquiry($customer);

        $this->assertSame(sprintf('ENQ-%d-0001', now()->year), $enquiry->enquiry_number);
        $this->assertSame(Enquiry::STATUS_NEW, $enquiry->status);
        $this->assertSame(Enquiry::SOURCE_PORTAL, $enquiry->source);
        $this->assertSame($customer->id, $enquiry->customer_id);
        $this->assertSame(1, $enquiry->styles()->count());
        $this->assertSame(500, $enquiry->styles()->first()->quantity);
        $this->assertDatabaseHas('activity_logs', ['action' => 'enquiry.created']);
    }

    public function test_numbers_continue_across_enquiries(): void
    {
        $this->enquiry();

        $this->assertSame(sprintf('ENQ-%d-0002', now()->year), $this->enquiry()->enquiry_number);
    }

    public function test_staff_can_enter_an_enquiry_for_a_buyer(): void
    {
        $customer = $this->customer();
        $enquiry = $this->enquiry($customer, null, Enquiry::SOURCE_STAFF);

        $this->assertSame(Enquiry::SOURCE_STAFF, $enquiry->source);
        $this->assertSame($customer->id, $enquiry->customer_id);
    }

    public function test_invalid_enquiries_are_rejected_with_field_errors(): void
    {
        $service = app(EnquiryService::class);
        $customer = $this->customer();
        $inactive = $this->customer(['is_active' => false]);
        $base = ['title' => 'Test', 'styles' => [$this->styleRow()]];

        $cases = [
            'no title' => [$customer, array_merge($base, ['title' => ' ']), 'title'],
            'no styles' => [$customer, array_merge($base, ['styles' => []]), 'styles'],
            'unknown garment' => [$customer, array_merge($base, ['styles' => [$this->styleRow(['garment_type' => 'spaceship'])]]), 'styles.0.garment_type'],
            'zero quantity' => [$customer, array_merge($base, ['styles' => [$this->styleRow(['quantity' => '0'])]]), 'styles.0.quantity'],
            'fractional quantity' => [$customer, array_merge($base, ['styles' => [$this->styleRow(['quantity' => '2.5'])]]), 'styles.0.quantity'],
            'huge quantity' => [$customer, array_merge($base, ['styles' => [$this->styleRow(['quantity' => '1000001'])]]), 'styles.0.quantity'],
            'negative target price' => [$customer, array_merge($base, ['styles' => [$this->styleRow(['target_price' => '-5'])]]), 'styles.0.target_price'],
            'three decimals' => [$customer, array_merge($base, ['styles' => [$this->styleRow(['target_price' => '1.234'])]]), 'styles.0.target_price'],
            'past target date' => [$customer, array_merge($base, ['target_date' => today()->subDay()->toDateString()]), 'target_date'],
            'too many styles' => [$customer, array_merge($base, ['styles' => array_fill(0, EnquiryService::MAX_STYLES + 1, $this->styleRow())]), 'styles'],
            'inactive buyer' => [$inactive, $base, 'customer_id'],
        ];

        foreach ($cases as $label => [$user, $data, $field]) {
            try {
                $service->create($user, $data, $user);
                $this->fail("Expected a validation error for: {$label}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), $label);
            }
        }

        $this->assertSame(0, Enquiry::query()->count());
    }

    public function test_a_staff_member_cannot_be_the_buyer_of_an_enquiry(): void
    {
        $this->expectException(ValidationException::class);
        $admin = $this->admin();
        app(EnquiryService::class)->create($admin, ['title' => 'x', 'styles' => [$this->styleRow()]], $admin);
    }

    public function test_styles_can_be_added_edited_and_removed_while_the_enquiry_is_editable(): void
    {
        $service = app(EnquiryService::class);
        $admin = $this->admin();
        $enquiry = $this->enquiry();

        $style = $service->addStyle($enquiry, $this->styleRow(['name' => 'Hoodie', 'garment_type' => 'hoodie', 'quantity' => '300']), $admin);
        $this->assertSame(2, $enquiry->styles()->count());

        $service->updateStyle($style, $this->styleRow(['name' => 'Zip hoodie', 'garment_type' => 'hoodie', 'quantity' => '350']), $admin);
        $this->assertSame('Zip hoodie', $style->fresh()->name);
        $this->assertSame(350, $style->fresh()->quantity);

        $service->deleteStyle($style, $admin);
        $this->assertSame(1, $enquiry->styles()->count());
    }

    public function test_a_style_with_a_cost_sheet_cannot_be_deleted(): void
    {
        $enquiry = $this->enquiry();
        $style = $enquiry->styles()->first();
        $this->cost($style);

        $this->expectException(ValidationException::class);
        app(EnquiryService::class)->deleteStyle($style, $this->admin());
    }

    public function test_the_request_is_frozen_once_a_quotation_has_been_sent(): void
    {
        $quotation = $this->sent();
        $enquiry = $quotation->enquiry;

        $this->assertSame(Enquiry::STATUS_QUOTED, $enquiry->fresh()->status);

        try {
            app(EnquiryService::class)->update($enquiry, ['title' => 'Changed after quoting'], $this->admin());
            $this->fail('Expected the enquiry to be frozen.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('enquiry', $e->errors());
        }

        $this->expectException(ValidationException::class);
        app(EnquiryService::class)->addStyle($enquiry, $this->styleRow(), $this->admin());
    }

    public function test_mark_in_review_only_moves_a_new_enquiry(): void
    {
        $service = app(EnquiryService::class);
        $enquiry = $this->enquiry();

        $this->assertSame(Enquiry::STATUS_IN_REVIEW, $service->markInReview($enquiry, $this->admin())->status);

        $quoted = $this->sent()->enquiry;
        $this->assertSame(Enquiry::STATUS_QUOTED, $service->markInReview($quoted, $this->admin())->status);
    }

    public function test_closing_an_enquiry_rejects_a_quotation_still_waiting(): void
    {
        $quotation = $this->sent();

        app(EnquiryService::class)->close($quotation->enquiry, 'Buyer found another supplier', $this->admin());

        $this->assertSame(Enquiry::STATUS_CLOSED, $quotation->enquiry->fresh()->status);
        $this->assertSame(Quotation::STATUS_REJECTED, $quotation->fresh()->status);
        $this->assertSame('staff', $quotation->fresh()->decision_source);
    }

    public function test_closing_needs_a_reason_and_a_closed_enquiry_cannot_be_closed_again(): void
    {
        $service = app(EnquiryService::class);
        $enquiry = $this->enquiry();

        try {
            $service->close($enquiry, ' ', $this->admin());
            $this->fail('Expected a reason to be required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $service->close($enquiry, 'Not needed', $this->admin());

        $this->expectException(ValidationException::class);
        $service->close($enquiry, 'Again', $this->admin());
    }

    // ----- Cost sheets -----

    public function test_the_cost_sheet_adds_the_margin_on_cost_and_rounds_half_up(): void
    {
        $style = $this->enquiry()->styles()->first();
        $costing = $this->cost($style, null, '12.5');

        $this->assertSame('159.75', (string) $costing->cost_per_piece);
        $this->assertSame('12.50', (string) $costing->margin_percent);
        // 159.75 x 12.5% = 19.96875, rounded half-up to 19.97
        $this->assertSame('179.72', (string) $costing->price_per_piece);
        $this->assertSame(3, $costing->items()->count());
    }

    public function test_saving_again_replaces_the_lines_and_keeps_one_sheet_per_style(): void
    {
        $style = $this->enquiry()->styles()->first();
        $this->cost($style);

        app(CostingService::class)->save($style, [
            'margin_percent' => '0',
            'items' => [['category' => 'fabric', 'description' => 'Cheaper fabric', 'cost_per_piece' => '100.00']],
        ], $this->admin());

        $this->assertSame(1, Costing::query()->where('style_id', $style->id)->count());
        $costing = $style->costing()->first();
        $this->assertSame(1, $costing->items()->count());
        $this->assertSame('100.00', (string) $costing->price_per_piece);
    }

    public function test_invalid_cost_sheets_are_rejected(): void
    {
        $style = $this->enquiry()->styles()->first();
        $service = app(CostingService::class);
        $admin = $this->admin();
        $material = Supplier::factory()->create();
        $inactiveFactory = Supplier::factory()->factory()->inactive()->create();
        $ok = [['category' => 'fabric', 'description' => 'Fabric', 'cost_per_piece' => '10.00']];

        $cases = [
            'no lines' => [['margin_percent' => '10', 'items' => []], 'items'],
            'margin over 100' => [['margin_percent' => '101', 'items' => $ok], 'margin_percent'],
            'negative margin' => [['margin_percent' => '-1', 'items' => $ok], 'margin_percent'],
            'text margin' => [['margin_percent' => 'abc', 'items' => $ok], 'margin_percent'],
            'unknown category' => [['margin_percent' => '10', 'items' => [['category' => 'magic', 'description' => 'x', 'cost_per_piece' => '1']]], 'items.0.category'],
            'blank description' => [['margin_percent' => '10', 'items' => [['category' => 'fabric', 'description' => ' ', 'cost_per_piece' => '1']]], 'items.0.description'],
            'zero cost' => [['margin_percent' => '10', 'items' => [['category' => 'fabric', 'description' => 'x', 'cost_per_piece' => '0']]], 'items.0.cost_per_piece'],
            'material supplier' => [['margin_percent' => '10', 'supplier_id' => $material->id, 'items' => $ok], 'supplier_id'],
            'inactive factory' => [['margin_percent' => '10', 'supplier_id' => $inactiveFactory->id, 'items' => $ok], 'supplier_id'],
        ];

        foreach ($cases as $label => [$data, $field]) {
            try {
                $service->save($style, $data, $admin);
                $this->fail("Expected a validation error for: {$label}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), $label);
            }
        }

        $this->assertSame(0, Costing::query()->count());
    }

    // ----- Quotations -----

    public function test_a_draft_quotation_uses_the_style_quantity_and_the_cost_sheet_price(): void
    {
        $enquiry = $this->enquiry();
        $this->cost($enquiry->styles()->first());
        $quotation = $this->quote($enquiry);

        $this->assertSame(sprintf('QT-%d-0001', now()->year), $quotation->quotation_number);
        $this->assertSame(Quotation::STATUS_DRAFT, $quotation->status);
        // 500 x 179.72
        $this->assertSame('89860.00', (string) $quotation->total);
        $item = $quotation->items()->first();
        $this->assertSame(500, $item->quantity);
        $this->assertSame('179.72', (string) $item->unit_price);
        $this->assertSame('89860.00', (string) $item->line_total);
    }

    public function test_explicit_quantity_and_price_override_the_defaults(): void
    {
        $enquiry = $this->enquiry();
        $this->cost($enquiry->styles()->first());
        $style = $enquiry->styles()->first();

        $quotation = $this->quote($enquiry, [['style_id' => $style->id, 'quantity' => '1000', 'unit_price' => '175.00']]);

        $this->assertSame('175000.00', (string) $quotation->total);
    }

    public function test_a_line_with_no_price_and_no_cost_sheet_is_refused(): void
    {
        $enquiry = $this->enquiry();

        try {
            $this->quote($enquiry);
            $this->fail('Expected a price to be required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items.0.unit_price', $e->errors());
        }

        $this->assertSame(0, Quotation::query()->count());
    }

    public function test_quotation_lines_must_belong_to_the_enquiry_and_not_repeat(): void
    {
        $enquiry = $this->enquiry();
        $other = $this->enquiry();
        $style = $enquiry->styles()->first();
        $foreign = $other->styles()->first();

        foreach ([
            'foreign style' => [['style_id' => $foreign->id, 'unit_price' => '10']],
            'repeated style' => [['style_id' => $style->id, 'unit_price' => '10'], ['style_id' => $style->id, 'unit_price' => '11']],
            'no lines' => [],
        ] as $label => $items) {
            try {
                $this->quote($enquiry, $items);
                $this->fail("Expected a validation error for: {$label}");
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors(), $label);
            }
        }
    }

    public function test_the_validity_date_must_be_today_or_later_and_not_too_far_away(): void
    {
        $enquiry = $this->enquiry();
        $style = $enquiry->styles()->first();
        $service = app(QuotationService::class);

        foreach ([today()->subDay()->toDateString(), today()->addDays(QuotationService::MAX_VALIDITY_DAYS + 1)->toDateString(), ''] as $date) {
            try {
                $service->createDraft($enquiry, ['valid_until' => $date, 'items' => [['style_id' => $style->id, 'unit_price' => '10']]], $this->admin());
                $this->fail("Expected the date '{$date}' to be refused.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('valid_until', $e->errors());
            }
        }
    }

    public function test_a_draft_can_be_edited_but_a_sent_quotation_cannot(): void
    {
        $enquiry = $this->enquiry();
        $style = $enquiry->styles()->first();
        $this->cost($style);
        $service = app(QuotationService::class);
        $quotation = $this->quote($enquiry);

        $service->updateDraft($quotation, [
            'valid_until' => today()->addDays(20)->toDateString(),
            'items' => [['style_id' => $style->id, 'quantity' => '600', 'unit_price' => '170.00']],
        ], $this->admin());

        $this->assertSame('102000.00', (string) $quotation->fresh()->total);
        $this->assertSame(1, $quotation->items()->count());

        $service->send($quotation, $this->admin());

        $this->expectException(ValidationException::class);
        $service->updateDraft($quotation, ['valid_until' => today()->addDays(20)->toDateString(), 'items' => [['style_id' => $style->id, 'unit_price' => '1']]], $this->admin());
    }

    public function test_sending_marks_the_quotation_sent_and_the_enquiry_quoted(): void
    {
        $quotation = $this->sent();

        $this->assertSame(Quotation::STATUS_SENT, $quotation->status);
        $this->assertNotNull($quotation->sent_at);
        $this->assertSame(Enquiry::STATUS_QUOTED, $quotation->enquiry->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'quotation.sent']);
    }

    public function test_only_one_quotation_per_enquiry_can_wait_for_an_answer(): void
    {
        $quotation = $this->sent();
        $second = $this->quote($quotation->enquiry);

        try {
            app(QuotationService::class)->send($second, $this->admin());
            $this->fail('Expected the second send to be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quotation', $e->errors());
        }

        $this->assertSame(Quotation::STATUS_DRAFT, $second->fresh()->status);
    }

    public function test_a_sent_quotation_cannot_be_sent_again(): void
    {
        $quotation = $this->sent();

        $this->expectException(ValidationException::class);
        app(QuotationService::class)->send($quotation, $this->admin());
    }

    public function test_accepting_moves_the_enquiry_to_accepted(): void
    {
        $quotation = $this->accepted();

        $this->assertSame(Quotation::STATUS_ACCEPTED, $quotation->status);
        $this->assertSame('customer', $quotation->decision_source);
        $this->assertNotNull($quotation->decided_at);
        $this->assertSame(Enquiry::STATUS_ACCEPTED, $quotation->enquiry->fresh()->status);
    }

    public function test_rejecting_sends_the_enquiry_back_to_review(): void
    {
        $sent = $this->sent();
        $rejected = app(QuotationService::class)->decide($sent, 'rejected', 'customer', 'Too expensive', $sent->customer);

        $this->assertSame(Quotation::STATUS_REJECTED, $rejected->status);
        $this->assertSame('Too expensive', $rejected->decision_note);
        $this->assertSame(Enquiry::STATUS_IN_REVIEW, $sent->enquiry->fresh()->status);
    }

    public function test_an_answer_can_only_be_given_once_and_only_a_valid_decision(): void
    {
        $service = app(QuotationService::class);
        $sent = $this->sent();

        try {
            $service->decide($sent, 'maybe', 'customer', null, $sent->customer);
            $this->fail('Expected an invalid decision to be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision', $e->errors());
        }

        $service->decide($sent, 'accepted', 'staff', 'Agreed by phone', $this->admin());

        $this->expectException(ValidationException::class);
        $service->decide($sent, 'rejected', 'customer', null, $sent->customer);
    }

    public function test_an_expired_quotation_cannot_be_accepted(): void
    {
        $sent = $this->sent();
        Quotation::query()->whereKey($sent->id)->update(['valid_until' => today()->subDay()->toDateString()]);
        $sent = $sent->fresh();

        $this->assertTrue($sent->isExpired());
        $this->assertSame('Expired', $sent->statusLabel());
        $this->assertFalse($sent->canDecide());

        try {
            app(QuotationService::class)->decide($sent, 'accepted', 'customer', null, $sent->customer);
            $this->fail('Expected a late acceptance to be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quotation', $e->errors());
        }

        $this->assertSame(Quotation::STATUS_SENT, $sent->fresh()->status);
    }

    // ----- Converting to an order -----

    public function test_an_accepted_quotation_becomes_one_order_with_hidden_style_products(): void
    {
        $factory = Supplier::factory()->factory()->create();
        $quotation = $this->accepted(null, $factory);

        $order = app(QuotationService::class)->convertToOrder($quotation, $this->convertData(), $this->admin());

        $this->assertSame($quotation->customer_id, $order->customer_id);
        $this->assertSame('89860.00', $order->load('items')->totalAmount());
        $this->assertSame(500, $order->totalQuantity());
        $this->assertSame($factory->id, $order->factory_id);
        $this->assertSame($order->id, $quotation->fresh()->order_id);
        $this->assertSame(Enquiry::STATUS_CONVERTED, $quotation->enquiry->fresh()->status);

        $product = Product::query()->findOrFail($order->items->first()->product_id);
        $this->assertFalse($product->is_listed);
        $this->assertTrue($product->is_made_to_order);
        $this->assertSame('179.72', (string) $product->unit_price);
        $this->assertSame(0, Product::query()->listed()->count());
        $this->assertFalse(Category::query()->where('slug', 'custom-styles')->firstOrFail()->is_active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'quotation.converted']);
    }

    public function test_a_quotation_cannot_be_converted_twice(): void
    {
        $quotation = $this->accepted();
        $service = app(QuotationService::class);
        $service->convertToOrder($quotation, $this->convertData(), $this->admin());

        try {
            $service->convertToOrder($quotation, $this->convertData(), $this->admin());
            $this->fail('Expected the second conversion to be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quotation', $e->errors());
        }

        $this->assertSame(1, Order::query()->count());
    }

    public function test_only_an_accepted_quotation_can_be_converted(): void
    {
        $sent = $this->sent();

        $this->expectException(ValidationException::class);
        app(QuotationService::class)->convertToOrder($sent, $this->convertData(), $this->admin());
    }

    public function test_the_moq_applies_and_a_failed_conversion_leaves_nothing_behind(): void
    {
        $quotation = $this->accepted(null, null, '50');

        try {
            app(QuotationService::class)->convertToOrder($quotation, $this->convertData(), $this->admin());
            $this->fail('Expected the minimum order quantity to block the conversion.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, Product::query()->count());
        $this->assertNull(Category::query()->where('slug', 'custom-styles')->first());
        $this->assertNull($quotation->fresh()->order_id);
        $this->assertSame(Enquiry::STATUS_ACCEPTED, $quotation->enquiry->fresh()->status);
    }

    public function test_staff_can_convert_below_the_moq_only_with_a_written_reason_that_is_audited(): void
    {
        $quotation = $this->accepted(null, null, '50');
        $service = app(QuotationService::class);

        try {
            $service->convertToOrder($quotation, $this->convertData() + ['below_moq_reason' => '   '], $this->admin());
            $this->fail('A blank reason must not override the MOQ.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('below_moq_reason', $e->errors());
        }

        $this->assertSame(0, Order::query()->count());

        $order = $service->convertToOrder($quotation->fresh(), $this->convertData() + ['below_moq_reason' => 'Sample run agreed by phone'], $this->admin());

        $this->assertSame(50, $order->items->sum('quantity'));
        $this->assertSame($order->id, $quotation->fresh()->order_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'quotation.converted']);
        $log = \App\Models\ActivityLog::query()->where('action', 'quotation.converted')->latest('id')->first();
        $this->assertTrue($log->metadata['moq_override'] ?? false);
        $this->assertSame('Sample run agreed by phone', $log->metadata['moq_override_reason'] ?? null);
    }

    public function test_a_quotation_at_or_above_the_moq_needs_no_reason_and_is_not_flagged(): void
    {
        $quotation = $this->accepted();

        $order = app(QuotationService::class)->convertToOrder($quotation, $this->convertData(), $this->admin());

        $log = \App\Models\ActivityLog::query()->where('action', 'quotation.converted')->latest('id')->first();
        $this->assertNotNull($order->id);
        $this->assertFalse($log->metadata['moq_override'] ?? true);
    }

    public function test_with_mixed_or_missing_factories_the_order_has_no_factory_yet(): void
    {
        $quotation = $this->accepted();

        $order = app(QuotationService::class)->convertToOrder($quotation, $this->convertData(), $this->admin());

        $this->assertNull($order->factory_id);
    }

    // ----- Samples -----

    public function test_a_sample_follows_the_allowed_steps(): void
    {
        $service = app(SampleService::class);
        $admin = $this->admin();
        $factory = Supplier::factory()->factory()->create();
        $style = $this->enquiry()->styles()->first();

        $sample = $service->request($style, ['sample_type' => 'fit', 'supplier_id' => $factory->id, 'due_date' => today()->addDays(10)->toDateString(), 'comments' => 'Check the collar'], $admin);
        $this->assertSame(Sample::STATUS_REQUESTED, $sample->status);
        $this->assertSame($factory->id, $sample->supplier_id);

        $sample = $service->updateStatus($sample, ['status' => 'in_development'], $admin);
        $this->assertSame(Sample::STATUS_IN_DEVELOPMENT, $sample->status);

        $sample = $service->updateStatus($sample, ['status' => 'sent', 'sent_on' => today()->toDateString()], $admin);
        $this->assertSame(today()->toDateString(), $sample->sent_on->toDateString());

        $sample = $service->updateStatus($sample, ['status' => 'approved'], $admin);
        $this->assertSame(Sample::STATUS_APPROVED, $sample->status);
        $this->assertTrue($sample->isFinal());
        $this->assertNotNull($sample->decided_on);
    }

    public function test_a_sample_cannot_skip_steps_or_leave_a_final_state(): void
    {
        $service = app(SampleService::class);
        $admin = $this->admin();
        $style = $this->enquiry()->styles()->first();
        $sample = $service->request($style, ['sample_type' => 'proto'], $admin);

        foreach (['approved', 'rejected', 'requested', 'nonsense'] as $status) {
            try {
                $service->updateStatus($sample, ['status' => $status], $admin);
                $this->fail("Expected '{$status}' to be refused from requested.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('status', $e->errors());
            }
        }

        $sample = $service->updateStatus($sample, ['status' => 'sent'], $admin);
        $sample = $service->updateStatus($sample, ['status' => 'rejected'], $admin);

        $this->expectException(ValidationException::class);
        $service->updateStatus($sample, ['status' => 'approved'], $admin);
    }

    public function test_a_sample_needs_a_known_type_a_real_factory_and_an_open_enquiry(): void
    {
        $service = app(SampleService::class);
        $admin = $this->admin();
        $enquiry = $this->enquiry();
        $style = $enquiry->styles()->first();
        $material = Supplier::factory()->create();

        foreach ([['sample_type' => 'gold'], ['sample_type' => 'fit', 'supplier_id' => $material->id]] as $data) {
            try {
                $service->request($style, $data, $admin);
                $this->fail('Expected the sample request to be refused.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        app(EnquiryService::class)->close($enquiry, 'Cancelled', $admin);

        $this->expectException(ValidationException::class);
        $service->request($style, ['sample_type' => 'fit'], $admin);
    }

    // ----- Factory assignment -----

    public function test_a_factory_can_be_assigned_changed_and_cleared(): void
    {
        $service = app(FactoryAssignmentService::class);
        $admin = $this->admin();
        $order = $this->placeOrder();
        $one = Supplier::factory()->factory()->create();
        $two = Supplier::factory()->factory()->create();

        $this->assertSame($one->id, $service->assign($order, $one->id, $admin)->factory_id);
        $this->assertSame($two->id, $service->assign($order, $two->id, $admin)->factory_id);
        $this->assertNull($service->assign($order, null, $admin)->factory_id);
        $this->assertSame(3, \App\Models\ActivityLog::query()->where('action', 'order.factory_assigned')->count());
    }

    public function test_only_an_active_factory_can_be_assigned_and_not_to_a_finished_order(): void
    {
        $service = app(FactoryAssignmentService::class);
        $admin = $this->admin();
        $order = $this->placeOrder();

        foreach ([Supplier::factory()->create()->id, Supplier::factory()->factory()->inactive()->create()->id, 99999] as $id) {
            try {
                $service->assign($order, $id, $admin);
                $this->fail('Expected the assignment to be refused.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('factory_id', $e->errors());
            }
        }

        $order->forceFill(['status' => Order::STATUS_DELIVERED])->save();

        $this->expectException(ValidationException::class);
        $service->assign($order, Supplier::factory()->factory()->create()->id, $admin);
    }

    // ----- Buyer portal and isolation -----

    public function test_a_buyer_sends_an_enquiry_from_the_portal_and_cannot_set_its_status(): void
    {
        $customer = $this->customer();

        $response = $this->actingAs($customer)->post(route('customer.enquiries.store'), [
            'title' => 'Polo shirts',
            'status' => 'converted',
            'customer_id' => $this->customer()->id,
            'styles' => [$this->styleRow()],
        ]);

        $enquiry = Enquiry::query()->firstOrFail();
        $response->assertRedirect(route('customer.enquiries.show', ['enquiryNumber' => $enquiry->enquiry_number]));
        $this->assertSame(Enquiry::STATUS_NEW, $enquiry->status);
        $this->assertSame($customer->id, $enquiry->customer_id);
        $this->assertSame(Enquiry::SOURCE_PORTAL, $enquiry->source);
    }

    public function test_the_portal_form_drops_blank_style_rows_and_shows_errors_for_bad_ones(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer)->post(route('customer.enquiries.store'), [
            'title' => 'Polo shirts',
            'styles' => [['name' => '', 'garment_type' => 't_shirt', 'quantity' => ''], $this->styleRow(['quantity' => 'lots'])],
        ])->assertSessionHasErrors();

        $this->assertSame(0, Enquiry::query()->count());

        $this->actingAs($customer)->post(route('customer.enquiries.store'), [
            'title' => 'Polo shirts',
            'styles' => [['name' => '', 'garment_type' => 't_shirt', 'quantity' => ''], $this->styleRow()],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Enquiry::query()->firstOrFail()->styles()->count());
    }

    public function test_a_buyer_sees_only_their_own_enquiries_and_quotations(): void
    {
        $mine = $this->customer();
        $other = $this->customer();
        $enquiry = $this->enquiry($mine);
        $quotation = $this->sent($other);

        $this->actingAs($mine)->get(route('customer.enquiries.index'))->assertOk()->assertSee($enquiry->enquiry_number)->assertDontSee($quotation->enquiry->enquiry_number);
        $this->actingAs($mine)->get(route('customer.enquiries.show', ['enquiryNumber' => $enquiry->enquiry_number]))->assertOk();
        $this->actingAs($other)->get(route('customer.enquiries.show', ['enquiryNumber' => $enquiry->enquiry_number]))->assertNotFound();
        $this->actingAs($mine)->get(route('customer.quotations.show', ['quotationNumber' => $quotation->quotation_number]))->assertNotFound();
        $this->actingAs($mine)->post(route('customer.quotations.decide', ['quotationNumber' => $quotation->quotation_number]), ['decision' => 'accepted'])->assertNotFound();
        $this->actingAs($mine)->post(route('customer.enquiries.withdraw', ['enquiryNumber' => $quotation->enquiry->enquiry_number]))->assertNotFound();

        $this->assertSame(Quotation::STATUS_SENT, $quotation->fresh()->status);
    }

    public function test_a_draft_quotation_does_not_exist_for_the_buyer(): void
    {
        $customer = $this->customer();
        $enquiry = $this->enquiry($customer);
        $this->cost($enquiry->styles()->first());
        $draft = $this->quote($enquiry);

        $this->actingAs($customer)->get(route('customer.quotations.show', ['quotationNumber' => $draft->quotation_number]))->assertNotFound();
        $this->actingAs($customer)->get(route('customer.enquiries.show', ['enquiryNumber' => $enquiry->enquiry_number]))->assertOk()->assertDontSee($draft->quotation_number);
    }

    public function test_the_buyer_sees_the_quoted_price_but_never_the_cost_sheet(): void
    {
        $customer = $this->customer();
        $quotation = $this->sent($customer);

        $page = $this->actingAs($customer)->get(route('customer.quotations.show', ['quotationNumber' => $quotation->quotation_number]));
        $page->assertOk()->assertSee('179.72')->assertSee('89,860.00')->assertSee('Prices are ex-factory.');
        // cost per piece 159.75, the fabric line and the margin are internal
        $page->assertDontSee('159.75')->assertDontSee('Pique fabric')->assertDontSee('Cutting and making')->assertDontSee('Margin')->assertDontSee('12.50');

        $enquiryPage = $this->actingAs($customer)->get(route('customer.enquiries.show', ['enquiryNumber' => $quotation->enquiry->enquiry_number]));
        $enquiryPage->assertOk()->assertDontSee('159.75')->assertDontSee('Pique fabric');
    }

    public function test_the_buyer_accepts_in_the_portal_and_cannot_answer_twice(): void
    {
        $customer = $this->customer();
        $quotation = $this->sent($customer);
        $url = route('customer.quotations.decide', ['quotationNumber' => $quotation->quotation_number]);

        $this->actingAs($customer)->post($url, ['decision' => 'accepted', 'note' => 'Go ahead'])->assertRedirect();
        $this->assertSame(Quotation::STATUS_ACCEPTED, $quotation->fresh()->status);
        $this->assertSame('customer', $quotation->fresh()->decision_source);

        $this->actingAs($customer)->post($url, ['decision' => 'rejected'])->assertForbidden();
        $this->assertSame(Quotation::STATUS_ACCEPTED, $quotation->fresh()->status);
    }

    public function test_a_buyer_cannot_accept_an_expired_quotation(): void
    {
        $customer = $this->customer();
        $quotation = $this->sent($customer);
        Quotation::query()->whereKey($quotation->id)->update(['valid_until' => today()->subDay()->toDateString()]);

        $this->actingAs($customer)->post(route('customer.quotations.decide', ['quotationNumber' => $quotation->quotation_number]), ['decision' => 'accepted'])->assertForbidden();
        $this->assertSame(Quotation::STATUS_SENT, $quotation->fresh()->status);
    }

    public function test_a_buyer_can_withdraw_an_open_enquiry(): void
    {
        $customer = $this->customer();
        $quotation = $this->sent($customer);

        $this->actingAs($customer)->post(route('customer.enquiries.withdraw', ['enquiryNumber' => $quotation->enquiry->enquiry_number]))->assertRedirect();

        $this->assertSame(Enquiry::STATUS_CLOSED, $quotation->enquiry->fresh()->status);
        $this->assertSame(Quotation::STATUS_REJECTED, $quotation->fresh()->status);
    }

    public function test_a_converted_enquiry_cannot_be_withdrawn(): void
    {
        $customer = $this->customer();
        $quotation = $this->accepted($customer);
        app(QuotationService::class)->convertToOrder($quotation, $this->convertData(), $this->admin());

        $this->actingAs($customer)->post(route('customer.enquiries.withdraw', ['enquiryNumber' => $quotation->enquiry->enquiry_number]))->assertForbidden();
    }

    // ----- Staff panel: permissions and pages -----

    public function test_the_merchandising_pages_need_the_merchandising_permission(): void
    {
        $enquiry = $this->enquiry();
        $style = $enquiry->styles()->first();
        $without = $this->staff(['orders']);
        $with = $this->staff(['merchandising']);

        foreach ([
            route('admin.enquiries.index'),
            route('admin.enquiries.create'),
            route('admin.enquiries.show', $enquiry),
            route('admin.costings.edit', $style),
            route('admin.quotations.index'),
            route('admin.quotations.create', $enquiry),
        ] as $url) {
            $this->actingAs($without)->get($url)->assertForbidden();
            $this->actingAs($with)->get($url)->assertOk();
        }
    }

    public function test_a_customer_cannot_reach_the_staff_merchandising_pages(): void
    {
        $customer = $this->customer();
        $enquiry = $this->enquiry($customer);

        $this->actingAs($customer)->get(route('admin.enquiries.index'))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.enquiries.show', $enquiry))->assertForbidden();
        $this->actingAs($customer)->get(route('admin.costings.edit', $enquiry->styles()->first()))->assertForbidden();
    }

    public function test_staff_pages_render_for_every_stage(): void
    {
        $staff = $this->staff(['merchandising', 'orders']);
        $factory = Supplier::factory()->factory()->create();
        $quotation = $this->accepted(null, $factory);
        $enquiry = $quotation->enquiry;
        $style = $enquiry->styles()->first();
        app(SampleService::class)->request($style, ['sample_type' => 'fit', 'supplier_id' => $factory->id], $staff);

        $this->actingAs($staff)->get(route('admin.enquiries.show', $enquiry))->assertOk()->assertSee($enquiry->enquiry_number)->assertSee('Fit sample');
        $this->actingAs($staff)->get(route('admin.quotations.show', $quotation))->assertOk()->assertSee('Convert to an order');
        $this->actingAs($staff)->get(route('admin.costings.edit', $style))->assertOk()->assertSee('179.72');
        $this->actingAs($staff)->get(route('admin.quotations.index'))->assertOk()->assertSee($quotation->quotation_number);

        $draftEnquiry = $this->enquiry();
        $this->cost($draftEnquiry->styles()->first());
        $draft = $this->quote($draftEnquiry);
        $this->actingAs($staff)->get(route('admin.quotations.edit', $draft))->assertOk();
        $this->actingAs($staff)->get(route('admin.styles.edit', $draftEnquiry->styles()->first()))->assertOk();
        $this->actingAs($staff)->get(route('admin.enquiries.edit', $draftEnquiry))->assertOk();
    }

    public function test_staff_create_an_enquiry_for_a_buyer_through_the_panel(): void
    {
        $staff = $this->staff(['merchandising']);
        $buyer = $this->customer();

        $this->actingAs($staff)->post(route('admin.enquiries.store'), [
            'customer_id' => $buyer->id,
            'title' => 'Phone enquiry',
            'styles' => [$this->styleRow()],
        ])->assertRedirect();

        $enquiry = Enquiry::query()->firstOrFail();
        $this->assertSame($buyer->id, $enquiry->customer_id);
        $this->assertSame(Enquiry::SOURCE_STAFF, $enquiry->source);
        $this->assertSame($staff->id, $enquiry->created_by);

        $this->actingAs($staff)->post(route('admin.enquiries.store'), ['title' => 'No buyer', 'styles' => [$this->styleRow()]])->assertSessionHasErrors('customer_id');
        $this->actingAs($staff)->post(route('admin.enquiries.store'), ['customer_id' => $staff->id, 'title' => 'Staff as buyer', 'styles' => [$this->styleRow()]])->assertSessionHasErrors('customer_id');
        $this->assertSame(1, Enquiry::query()->count());
    }

    public function test_the_cost_sheet_form_saves_and_ignores_blank_rows(): void
    {
        $staff = $this->staff(['merchandising']);
        $style = $this->enquiry()->styles()->first();

        $this->actingAs($staff)->put(route('admin.costings.update', $style), [
            'margin_percent' => '12.5',
            'items' => [
                ['category' => 'fabric', 'description' => '', 'cost_per_piece' => ''],
                ['category' => 'fabric', 'description' => 'Pique fabric', 'cost_per_piece' => '120.00'],
                ['category' => 'cm', 'description' => 'Making', 'cost_per_piece' => '39.75'],
            ],
        ])->assertRedirect(route('admin.enquiries.show', $style->enquiry_id));

        $this->assertSame('179.72', (string) $style->costing()->first()->price_per_piece);
    }

    public function test_the_quotation_form_keeps_only_ticked_lines(): void
    {
        $staff = $this->staff(['merchandising']);
        $enquiry = $this->enquiry(null, [$this->styleRow(['name' => 'Polo']), $this->styleRow(['name' => 'Tee', 'garment_type' => 't_shirt'])]);
        [$polo, $tee] = $enquiry->styles()->orderBy('id')->get()->all();
        $this->cost($polo);

        $this->actingAs($staff)->post(route('admin.quotations.store', $enquiry), [
            'valid_until' => today()->addDays(10)->toDateString(),
            'items' => [
                $polo->id => ['style_id' => $polo->id, 'include' => '1', 'quantity' => '', 'unit_price' => ''],
                $tee->id => ['style_id' => $tee->id, 'quantity' => '', 'unit_price' => ''],
            ],
        ])->assertSessionHasNoErrors();

        $quotation = Quotation::query()->firstOrFail();
        $this->assertSame(1, $quotation->items()->count());
        $this->assertSame($polo->id, $quotation->items()->first()->style_id);
    }

    public function test_converting_needs_both_merchandising_and_orders_permissions(): void
    {
        $quotation = $this->accepted();
        $url = route('admin.quotations.convert', $quotation);

        $this->actingAs($this->staff(['merchandising']))->post($url, $this->convertData())->assertForbidden();
        $this->actingAs($this->staff(['orders']))->post($url, $this->convertData())->assertForbidden();
        $this->assertSame(0, Order::query()->count());

        $both = $this->staff(['merchandising', 'orders']);
        $this->actingAs($both)->post($url, $this->convertData())->assertRedirect();

        $order = Order::query()->firstOrFail();
        $this->assertSame($order->id, $quotation->fresh()->order_id);
    }

    public function test_the_convert_form_requires_a_delivery_address_and_contact_number(): void
    {
        $quotation = $this->accepted();

        $this->actingAs($this->staff(['merchandising', 'orders']))
            ->post(route('admin.quotations.convert', $quotation), ['requested_date' => today()->addDays(30)->toDateString()])
            ->assertSessionHasErrors(['delivery_address', 'contact_number']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_staff_can_record_an_answer_given_outside_the_portal(): void
    {
        $quotation = $this->sent();

        $this->actingAs($this->staff(['merchandising']))
            ->post(route('admin.quotations.decide', $quotation), ['decision' => 'accepted', 'note' => 'Confirmed by phone'])
            ->assertRedirect();

        $fresh = $quotation->fresh();
        $this->assertSame(Quotation::STATUS_ACCEPTED, $fresh->status);
        $this->assertSame('staff', $fresh->decision_source);
    }

    public function test_the_order_page_assigns_a_factory_only_for_staff_with_the_orders_permission(): void
    {
        $order = $this->placeOrder();
        $factory = Supplier::factory()->factory()->create();
        $url = route('admin.orders.factory', $order);

        $this->actingAs($this->staff(['merchandising']))->post($url, ['factory_id' => $factory->id])->assertForbidden();
        $this->assertNull($order->fresh()->factory_id);

        $staff = $this->staff(['orders']);
        $this->actingAs($staff)->post($url, ['factory_id' => $factory->id])->assertRedirect();
        $this->assertSame($factory->id, $order->fresh()->factory_id);

        $this->actingAs($staff)->get(route('admin.orders.show', $order))->assertOk()->assertSee($factory->name);
        $this->actingAs($staff)->post($url, ['factory_id' => Supplier::factory()->create()->id])->assertSessionHasErrors('factory_id');
        $this->assertSame($factory->id, $order->fresh()->factory_id);
    }

    public function test_style_products_never_appear_in_the_public_catalogue(): void
    {
        $quotation = $this->accepted();
        app(QuotationService::class)->convertToOrder($quotation, $this->convertData(), $this->admin());
        $product = Product::query()->firstOrFail();

        $this->get(route('catalog.index'))->assertOk()->assertDontSee($product->name);
    }
}

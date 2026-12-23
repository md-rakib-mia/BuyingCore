<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Supplier;
use App\Services\AccountsService;
use App\Services\ExpenseService;
use App\Services\InvoiceService;
use App\Services\PurchaseService;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

/**
 * Expenses and the accounts summary. Every figure is checked against hand-calculated values.
 */
class AccountsTest extends TestCase
{
    private function expense(array $override = [])
    {
        return app(ExpenseService::class)->record(array_merge([
            'expense_date' => today()->toDateString(),
            'category' => 'office',
            'amount' => '100.55',
            'method' => 'cash',
            'description' => 'Printer paper',
        ], $override), $this->admin());
    }

    /** Builds: 1000.00 invoice with 400.00 received; 1250.30 PO with 250.10 paid; expenses 100.55 + 200.00 (+ a voided 50.00). */
    private function seedMoney(): void
    {
        $admin = $this->admin();

        $invoice = Invoice::factory()->issued('1000.00')->create();
        app(InvoiceService::class)->recordPayment($invoice, ['amount' => '400.00', 'method' => 'cash', 'payment_date' => today()->toDateString()], $admin);

        $purchases = app(PurchaseService::class);
        $po = $purchases->createDraft([
            'supplier_id' => Supplier::factory()->create()->id,
            'order_date' => today()->toDateString(),
            'items' => [
                ['description' => 'Cotton fabric', 'unit' => 'kg', 'quantity' => '100', 'unit_cost' => '12.50'],
                ['description' => 'Buttons', 'unit' => 'pcs', 'quantity' => '3', 'unit_cost' => '0.10'],
            ],
        ], $admin);
        $purchases->markOrdered($po, $admin);
        $purchases->recordPayment($po, ['amount' => '250.10', 'method' => 'cash', 'payment_date' => today()->toDateString()], $admin);

        $this->expense(['amount' => '100.55']);
        $this->expense(['amount' => '200.00', 'category' => 'transport', 'description' => 'Courier to Chattogram']);
        $wrong = $this->expense(['amount' => '50.00', 'category' => 'other', 'description' => 'Entered twice']);
        app(ExpenseService::class)->void($wrong, 'Duplicate entry', $admin);
    }

    public function test_the_summary_matches_the_hand_calculated_figures(): void
    {
        $this->seedMoney();

        $s = app(AccountsService::class)->summary(now()->startOfMonth(), now());

        $this->assertSame('400.00', $s['money_in']);
        $this->assertSame('250.10', $s['supplier_paid']);
        $this->assertSame('300.55', $s['expenses']);
        $this->assertSame('550.65', $s['money_out']);
        $this->assertSame('-150.65', $s['net_cash']);

        $this->assertSame('1000.00', $s['invoiced']);
        $this->assertSame('1250.30', $s['purchased']);
        $this->assertSame('1550.85', $s['costs']);
        $this->assertSame('-550.85', $s['accrual_result']);

        $this->assertSame('600.00', $s['receivable']);
        $this->assertSame('1000.20', $s['payable']);

        $this->assertSame('100.55', $s['expenses_by_category']['office']['total']);
        $this->assertSame('200.00', $s['expenses_by_category']['transport']['total']);
        $this->assertSame('0.00', $s['expenses_by_category']['other']['total'], 'the voided entry does not count');
    }

    public function test_the_period_filter_excludes_money_outside_the_dates(): void
    {
        $this->seedMoney();
        $this->expense(['expense_date' => today()->subDays(60)->toDateString(), 'amount' => '999.00', 'description' => 'Old rent']);

        $thisMonth = app(AccountsService::class)->summary(today()->startOfMonth(), today());
        $wide = app(AccountsService::class)->summary(today()->subDays(90), today());

        $this->assertSame('300.55', $thisMonth['expenses']);
        $this->assertSame('1299.55', $wide['expenses']);
    }

    public function test_cancelled_invoices_and_cancelled_or_draft_pos_do_not_count(): void
    {
        $admin = $this->admin();
        Invoice::factory()->issued('500.00')->cancelled()->create();

        $purchases = app(PurchaseService::class);
        $draft = $purchases->createDraft([
            'supplier_id' => Supplier::factory()->create()->id,
            'order_date' => today()->toDateString(),
            'items' => [['description' => 'Thread', 'unit' => 'pcs', 'quantity' => '10', 'unit_cost' => '5.00']],
        ], $admin);

        $s = app(AccountsService::class)->summary(today()->startOfMonth(), today());

        $this->assertSame('0.00', $s['invoiced']);
        $this->assertSame('0.00', $s['receivable']);
        $this->assertSame('0.00', $s['purchased']);
        $this->assertSame('0.00', $s['payable']);
        $this->assertSame('draft', $draft->fresh()->status);
    }

    // ----- Expenses -----

    public function test_an_expense_is_recorded_with_the_recorder_and_audited(): void
    {
        $expense = $this->expense();

        $this->assertSame('100.55', (string) $expense->amount);
        $this->assertNotNull($expense->recorded_by);
        $this->assertFalse($expense->isVoided());
        $this->assertDatabaseHas('activity_logs', ['action' => 'expense.recorded']);
    }

    public function test_bad_expenses_are_refused(): void
    {
        $service = app(ExpenseService::class);
        $ok = ['expense_date' => today()->toDateString(), 'category' => 'office', 'amount' => '10.00', 'method' => 'cash', 'description' => 'x'];

        $bad = [
            'zero amount' => [['amount' => '0'], 'amount'],
            'three decimals' => [['amount' => '1.999'], 'amount'],
            'unknown category' => [['category' => 'party'], 'category'],
            'unknown method' => [['method' => 'gold'], 'method'],
            'non-cash without reference' => [['method' => 'bank'], 'reference_number'],
            'blank description' => [['description' => '  '], 'description'],
            'future date' => [['expense_date' => today()->addDay()->toDateString()], 'expense_date'],
            'unknown supplier' => [['supplier_id' => 99999], 'supplier_id'],
            'unknown order' => [['order_id' => 99999], 'order_id'],
        ];

        foreach ($bad as $label => [$override, $field]) {
            try {
                $service->record(array_merge($ok, $override), $this->admin());
                $this->fail("Expected a validation error for: {$label}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors(), $label);
            }
        }

        $this->assertSame(0, Expense::query()->count());
    }

    public function test_voiding_needs_a_reason_works_once_and_keeps_the_row(): void
    {
        $service = app(ExpenseService::class);
        $expense = $this->expense();

        try {
            $service->void($expense, ' ', $this->admin());
            $this->fail('A reason is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason', $e->errors());
        }

        $voided = $service->void($expense, 'Wrong amount', $this->admin());
        $this->assertTrue($voided->isVoided());
        $this->assertSame('Wrong amount', $voided->void_reason);
        $this->assertDatabaseHas('expenses', ['id' => $expense->id]);

        $this->expectException(ValidationException::class);
        $service->void($expense, 'Again', $this->admin());
    }

    public function test_the_expense_pages_work_end_to_end(): void
    {
        $this->actingAs($this->staff(['accounts']));

        $this->get(route('admin.expenses.create'))->assertOk();
        $this->post(route('admin.expenses.store'), [
            'expense_date' => today()->toDateString(),
            'category' => 'utility',
            'amount' => '1500.00',
            'method' => 'bank',
            'reference_number' => 'TRX-77',
            'description' => 'Electricity bill',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.expenses.index'));

        $expense = Expense::query()->firstOrFail();
        $this->get(route('admin.expenses.index'))->assertOk()->assertSee('Electricity bill');

        $this->post(route('admin.expenses.void', $expense), ['reason' => 'Paid twice'])->assertSessionHasNoErrors();
        $this->assertTrue($expense->fresh()->isVoided());

        $this->get(route('admin.expenses.index', ['hide_voided' => 1]))->assertOk()->assertDontSee('Electricity bill');
        $this->get(route('admin.accounts.index'))->assertOk()->assertSee('Net cash');
        $this->get(route('admin.accounts.index', ['from' => '2026-01-01', 'to' => '2026-01-31']))->assertOk();
        $this->get(route('admin.accounts.index', ['from' => 'garbage', 'to' => '<script>']))->assertOk();
    }

    public function test_expenses_cannot_be_edited_or_deleted_over_http(): void
    {
        $expense = $this->expense();
        $this->actingAs($this->staff(['accounts']));

        // No such route exists: 404 (or 405) both mean "cannot be done over HTTP".
        $this->assertContains($this->put('/admin/expenses/'.$expense->id, ['amount' => '1.00'])->getStatusCode(), [404, 405]);
        $this->assertContains($this->delete('/admin/expenses/'.$expense->id)->getStatusCode(), [404, 405]);
        $this->assertSame('100.55', (string) $expense->fresh()->amount);
    }

    public function test_the_form_cannot_set_the_recorder_or_void_fields(): void
    {
        $other = $this->admin();
        $this->actingAs($staff = $this->staff(['accounts']));

        $this->post(route('admin.expenses.store'), [
            'expense_date' => today()->toDateString(),
            'category' => 'office',
            'amount' => '10.00',
            'method' => 'cash',
            'description' => 'Tea',
            'recorded_by' => $other->id,
            'voided_at' => now()->toDateTimeString(),
        ])->assertSessionHasNoErrors();

        $expense = Expense::query()->firstOrFail();
        $this->assertSame($staff->id, $expense->recorded_by);
        $this->assertNull($expense->voided_at);
    }

    public function test_only_users_with_the_accounts_permission_see_money_pages(): void
    {
        $expense = $this->expense();

        foreach ([$this->staff(['orders', 'invoices', 'payments', 'suppliers', 'reports']), $this->customer()] as $user) {
            $this->actingAs($user);
            $this->get(route('admin.accounts.index'))->assertForbidden();
            $this->get(route('admin.expenses.index'))->assertForbidden();
            $this->get(route('admin.expenses.create'))->assertForbidden();
            $this->post(route('admin.expenses.void', $expense), ['reason' => 'x'])->assertForbidden();
        }

        $this->assertFalse($expense->fresh()->isVoided());
    }

    public function test_supplier_payments_in_the_money_flow_stay_append_only(): void
    {
        $this->seedMoney();

        $this->expectException(LogicException::class);
        \App\Models\PurchasePayment::query()->firstOrFail()->update(['amount' => '1.00']);
    }
}

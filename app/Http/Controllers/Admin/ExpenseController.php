<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ExpenseRequest;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Supplier;
use App\Services\ExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Expense::class);

        $expenses = Expense::query()
            ->with(['recorder', 'supplier', 'order'])
            ->when(array_key_exists((string) $request->query('category'), Expense::CATEGORY_LABELS), fn ($q) => $q->where('category', $request->query('category')))
            ->when($request->boolean('hide_voided'), fn ($q) => $q->active())
            ->latest('expense_date')->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.expenses.index', ['expenses' => $expenses]);
    }

    public function create(): View
    {
        $this->authorize('create', Expense::class);

        return view('admin.expenses.form', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'customerOrders' => Order::query()->latest('id')->limit(200)->get(['id', 'order_number']),
        ]);
    }

    public function store(ExpenseRequest $request, ExpenseService $expenses): RedirectResponse
    {
        $expenses->record($request->validated(), $request->user());

        return redirect()->route('admin.expenses.index')->with('success', 'Expense recorded.');
    }

    public function void(Request $request, Expense $expense, ExpenseService $expenses): RedirectResponse
    {
        $this->authorize('void', $expense);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $expenses->void($expense, $data['reason'], $request->user());

        return back()->with('success', 'Expense voided. It no longer counts in any total.');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\UserAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAnyCustomer', User::class);

        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'active' => ['nullable', 'in:0,1'],
        ]);

        $term = trim((string) ($data['q'] ?? ''));

        $customers = User::query()->customers()->withCount('orders')
            ->when($term !== '', fn ($q) => $q->where(function ($w) use ($term) {
                // Phone numbers are encrypted, so they are matched through the blind index (exact number only).
                $w->where('name', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('username', 'like', "%{$term}%")->orWhere(fn ($p) => $p->wherePhone($term));
            }))
            ->when(isset($data['active']), fn ($q) => $q->where('is_active', (bool) $data['active']))
            ->latest('id')->paginate(15)->withQueryString();

        return view('admin.customers.index', ['customers' => $customers, 'filters' => $data]);
    }

    public function show(User $customer): View
    {
        abort_unless($customer->isCustomer(), 404);
        $this->authorize('viewCustomer', $customer);

        return view('admin.customers.show', [
            'customer' => $customer,
            'orders' => Order::query()->where('customer_id', $customer->id)->with('items')->latest('id')->paginate(10),
            'invoices' => Invoice::query()->where('customer_id', $customer->id)->where('status', '!=', Invoice::STATUS_DRAFT)->latest('id')->limit(10)->get(),
        ]);
    }

    public function toggle(Request $request, User $customer, UserAdminService $users): RedirectResponse
    {
        abort_unless($customer->isCustomer(), 404);
        $this->authorize('manageCustomer', $customer);

        $users->setActive($customer, ! $customer->is_active, $request->user());

        return back()->with('success', $customer->is_active ? 'Customer account activated.' : 'Customer account deactivated.');
    }
}

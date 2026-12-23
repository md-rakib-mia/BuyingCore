<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\MessageService;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, MessageService $messages): View
    {
        $user = $request->user();

        $byStatus = Order::query()->forCustomer($user)->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $outstanding = Invoice::query()->forCustomer($user)->outstanding()->get(['id', 'total', 'amount_paid']);
        $balance = '0.00';

        foreach ($outstanding as $invoice) {
            $balance = Money::add($balance, Money::sub($invoice->total, $invoice->amount_paid));
        }

        return view('customer.dashboard', [
            'byStatus' => $byStatus,
            'activeOrders' => $byStatus->only([Order::STATUS_PLACED, Order::STATUS_IN_PRODUCTION, Order::STATUS_READY, Order::STATUS_DISPATCHED])->sum(),
            'recentOrders' => Order::query()->forCustomer($user)->with('items')->latest('id')->limit(5)->get(),
            'outstandingCount' => $outstanding->count(),
            'outstandingBalance' => $balance,
            'unreadMessages' => $messages->unreadForCustomer($user),
            'notifications' => $user->unreadNotifications()->limit(5)->get(),
        ]);
    }
}

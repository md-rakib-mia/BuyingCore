<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\FollowUpTask;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Each tile appears only if the signed-in team member holds the matching permission. */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $data = ['can' => [
            'orders' => $user->hasPermission('orders'),
            'deliveries' => $user->hasPermission('deliveries'),
            'invoices' => $user->hasPermission('invoices'),
            'payments' => $user->hasPermission('payments'),
            'messages' => $user->hasPermission('messages'),
            'followups' => $user->can('view-follow-ups'),
        ]];

        if ($data['can']['orders']) {
            $data['byStatus'] = Order::query()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');
            $data['ordersToday'] = Order::query()->where('placed_at', '>=', now()->startOfDay())->count();
            $data['recentOrders'] = Order::query()->with('items')->latest('id')->limit(8)->get();

            $days = collect(range(13, 0))->map(fn (int $i) => now()->subDays($i)->startOfDay());
            $perDay = Order::query()->where('placed_at', '>=', $days->first())->pluck('placed_at')
                ->countBy(fn (Carbon $at) => $at->timezone(config('app.timezone'))->format('Y-m-d'));

            $data['chart'] = [
                'labels' => $days->map(fn (Carbon $d) => $d->format('d M'))->all(),
                'orders' => $days->map(fn (Carbon $d) => (int) ($perDay[$d->format('Y-m-d')] ?? 0))->all(),
                'statusLabels' => array_values(array_map(fn ($s) => Order::LABELS[$s], Order::STATUSES)),
                'statusCounts' => array_values(array_map(fn ($s) => (int) ($data['byStatus'][$s] ?? 0), Order::STATUSES)),
            ];
        }

        if ($data['can']['orders']) {
            $data['overdueTa'] = \App\Models\TaMilestone::query()->overdue()->onLiveOrders()->count();
        }

        if ($data['can']['deliveries']) {
            $data['delayedCount'] = Delivery::query()->delayed()->count();
        }

        if ($data['can']['invoices']) {
            $outstanding = Invoice::query()->outstanding()->get(['total', 'amount_paid']);
            $balance = '0.00';

            foreach ($outstanding as $invoice) {
                $balance = Money::add($balance, Money::sub($invoice->total, $invoice->amount_paid));
            }

            $data['outstandingCount'] = $outstanding->count();
            $data['outstandingBalance'] = $balance;
            $data['overdueCount'] = Invoice::query()->overdue()->count();
        }

        if ($data['can']['payments']) {
            $received = '0.00';

            foreach (Payment::query()->where('payment_date', '>=', now()->subDays(30)->toDateString())->pluck('amount') as $amount) {
                $received = Money::add($received, $amount);
            }

            $data['received30'] = $received;
        }

        if ($data['can']['messages']) {
            $data['unreadMessages'] = Message::query()->unreadByAdmin()->count();
        }

        if ($data['can']['followups']) {
            $data['dueTasks'] = FollowUpTask::query()->open()->dueWithin(7)->count();
            $data['overdueTasks'] = FollowUpTask::query()->open()->overdue()->count();
        }

        return view('admin.dashboard', $data);
    }
}

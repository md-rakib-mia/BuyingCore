<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\TaMilestone;
use App\Models\User;
use App\Services\TaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Time & Action calendar. Guarded by the "orders" permission (route middleware) and OrderPolicy. */
class TaController extends Controller
{
    private const FIELDS = ['name', 'planned_date', 'responsible_id', 'notes'];

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Order::class);

        $filter = in_array($request->query('show'), ['overdue', 'soon'], true) ? $request->query('show') : 'all';
        $mine = $request->boolean('mine');
        $soonLimit = today()->addDays((int) config('buyingcore.ta.due_soon_days'));

        $base = TaMilestone::query()->open()->onLiveOrders();
        $mine && $base->where('responsible_id', $request->user()->id);

        $counts = [
            'overdue' => (clone $base)->whereDate('planned_date', '<', today())->count(),
            'soon' => (clone $base)->whereDate('planned_date', '>=', today())->whereDate('planned_date', '<=', $soonLimit)->count(),
            'open' => (clone $base)->count(),
        ];

        $list = (clone $base)->with(['order:id,order_number,customer_name,status,requested_date', 'responsible:id,name'])->orderBy('planned_date')->orderBy('id');
        $filter === 'overdue' && $list->whereDate('planned_date', '<', today());
        $filter === 'soon' && $list->whereDate('planned_date', '>=', today())->whereDate('planned_date', '<=', $soonLimit);

        $milestones = $list->limit(300)->get();

        return view('admin.ta.index', [
            'counts' => $counts,
            'filter' => $filter,
            'mine' => $mine,
            'groups' => [
                'Overdue' => $milestones->filter(fn (TaMilestone $m) => $m->state() === TaMilestone::STATE_OVERDUE),
                'Due soon' => $milestones->filter(fn (TaMilestone $m) => $m->state() === TaMilestone::STATE_DUE_SOON),
                'Upcoming' => $milestones->filter(fn (TaMilestone $m) => $m->state() === TaMilestone::STATE_UPCOMING),
            ],
            'truncated' => $milestones->count() >= 300,
            'uncovered' => Order::query()->whereNotIn('status', [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED])
                ->whereDoesntHave('taMilestones')->orderBy('requested_date')->limit(20)->get(['id', 'order_number', 'customer_name', 'requested_date']),
        ]);
    }

    public function generate(Request $request, Order $order, TaService $ta): RedirectResponse
    {
        $this->authorize('update', $order);

        $data = $request->validate(['target_date' => ['required', 'date_format:Y-m-d']]);
        $made = $ta->generate($order, $data['target_date'], $request->user());

        return $this->back($order)->with('success', count($made).' milestones created from the template. Adjust any date that does not fit this order.');
    }

    public function store(Request $request, Order $order, TaService $ta): RedirectResponse
    {
        $this->authorize('update', $order);

        $ta->add($order, $this->rules($request), $request->user());

        return $this->back($order)->with('success', 'Milestone added.');
    }

    public function update(Request $request, TaMilestone $milestone, TaService $ta): RedirectResponse
    {
        $order = Order::query()->findOrFail($milestone->order_id);
        $this->authorize('update', $order);

        $ta->update($milestone, $this->rules($request), $request->user());

        return $this->back($order)->with('success', 'Milestone updated.');
    }

    public function complete(Request $request, TaMilestone $milestone, TaService $ta): RedirectResponse
    {
        $order = Order::query()->findOrFail($milestone->order_id);
        $this->authorize('update', $order);

        $data = $request->validate(['completed_on' => ['nullable', 'date_format:Y-m-d']]);
        $ta->complete($milestone, $data['completed_on'] ?? null, $request->user());

        return $this->back($order, $request)->with('success', 'Milestone marked done.');
    }

    public function reopen(Request $request, TaMilestone $milestone, TaService $ta): RedirectResponse
    {
        $order = Order::query()->findOrFail($milestone->order_id);
        $this->authorize('update', $order);

        $ta->reopen($milestone, $request->user());

        return $this->back($order)->with('success', 'Milestone reopened.');
    }

    public function destroy(Request $request, TaMilestone $milestone, TaService $ta): RedirectResponse
    {
        $order = Order::query()->findOrFail($milestone->order_id);
        $this->authorize('update', $order);

        $ta->delete($milestone, $request->user());

        return $this->back($order)->with('success', 'Milestone removed.');
    }

    /** @return array<string, mixed> */
    private function rules(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'planned_date' => ['required', 'date_format:Y-m-d'],
            'responsible_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]) + array_fill_keys(self::FIELDS, null);
    }

    /** Back to the page the action came from: the T&A overview if it started there, else the order. */
    private function back(Order $order, ?Request $request = null): RedirectResponse
    {
        if ($request?->input('from') === 'overview') {
            return redirect()->route('admin.ta.index', array_filter(['show' => $request->input('show'), 'mine' => $request->input('mine')]));
        }

        return redirect()->to(route('admin.orders.show', $order).'#ta');
    }
}

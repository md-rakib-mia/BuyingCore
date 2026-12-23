<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BulkOrderStatusRequest;
use App\Http\Requests\Admin\CancelOrderRequest;
use App\Http\Requests\Admin\ChangeOrderStatusRequest;
use App\Http\Requests\Admin\UpdateOrderRequest;
use App\Models\Order;
use App\Models\Supplier;
use App\Services\DocumentService;
use App\Services\OrderService;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Order::class);

        $filters = $this->filters($request);

        $orders = $this->filtered($filters)
            ->with(['items', 'customer:id,name'])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'filters' => $filters,
            'statuses' => Order::LABELS,
        ]);
    }

    public function show(Order $order): View
    {
        $this->authorize('view', $order);

        $order->load([
            'items',
            'customer:id,name,email',
            'assignedFactory:id,name',
            'deliveries.items',
            'invoices',
            'followUpTasks',
            'productionEntries.assignee:id,name',
            'taMilestones.responsible:id,name',
        ]);

        $produced = $order->productionEntries
            ->groupBy('order_item_id')
            ->map(fn ($group) => (int) $group->sum('produced_quantity'));

        return view('admin.orders.show', [
            'order' => $order,
            'produced' => $produced,
            'statuses' => Order::LABELS,
            'allowedNext' => Order::TRANSITIONS[$order->status] ?? [],
            'factories' => Supplier::query()->factories()->active()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function edit(Order $order): View
    {
        $this->authorize('update', $order);

        return view('admin.orders.edit', ['order' => $order]);
    }

    public function update(UpdateOrderRequest $request, Order $order, OrderService $orders): RedirectResponse
    {
        $orders->updateDetails($order, $request->validated(), $request->user());

        return redirect()->route('admin.orders.show', $order)->with('success', 'Order details updated.');
    }

    public function status(ChangeOrderStatusRequest $request, Order $order, OrderService $orders): RedirectResponse
    {
        $orders->changeStatus($order, $request->validated('status'), $request->user(), $request->validated('reason'));

        return back()->with('success', 'Order status updated.');
    }

    public function cancel(CancelOrderRequest $request, Order $order, OrderService $orders): RedirectResponse
    {
        $this->authorize('cancel', $order);

        $orders->cancel($order, $request->user(), $request->validated('reason'));

        return back()->with('success', 'Order cancelled.');
    }

    public function bulkStatus(BulkOrderStatusRequest $request, OrderService $orders): RedirectResponse
    {
        $result = $orders->bulkChangeStatus(
            $request->validated('order_ids'),
            $request->validated('status'),
            $request->user(),
            $request->validated('reason')
        );

        $ok = count($result['updated'] ?? []);
        $failed = $result['failed'] ?? [];

        $redirect = back()->with('success', "{$ok} order(s) updated.");

        if ($failed !== []) {
            $numbers = Order::query()->whereIn('id', array_keys($failed))->pluck('order_number', 'id');

            $redirect->with(
                'warning',
                count($failed).' order(s) could not be moved: '
                .collect($failed)
                    ->map(fn ($reason, $id) => ($numbers[$id] ?? "#{$id}")." ({$reason})")
                    ->implode('; ')
            );
        }

        return $redirect;
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('export', Order::class);

        $filters = $this->filters($request);

        $rows = (function () use ($filters) {
            foreach ($this->filtered($filters)->with('items')->lazyById(500) as $order) {
                yield [
                    $order->order_number,
                    $order->placed_at?->format('Y-m-d H:i'),
                    $order->customer_name,
                    $order->statusLabel(),
                    $order->totalQuantity(),
                    $order->totalAmount(),
                    $order->requested_date?->format('Y-m-d'),
                ];
            }
        })();

        return Csv::stream(
            'orders-'.now()->format('Ymd-His'),
            ['Order #', 'Placed', 'Customer', 'Status', 'Quantity', 'Amount (BDT)', 'Requested date'],
            $rows
        );
    }

    public function slip(Order $order, DocumentService $documents): View
    {
        $this->authorize('view', $order);

        return view('documents.order-slip', $documents->orderSlip($order));
    }

    public function slipPdf(Order $order, DocumentService $documents): Response
    {
        $this->authorize('view', $order);

        return $documents->pdfResponse(
            $documents->pdf('documents.order-slip', $documents->orderSlip($order, true)),
            'order-slip-'.$order->order_number
        );
    }

    /** @return array{q: ?string, status: ?string, from: ?string, to: ?string} */
    private function filters(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'in:'.implode(',', Order::STATUSES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        // Ignore malformed query filters rather than breaking list views with redirect loops.
        $clean = $validator->fails() ? [] : $validator->validated();

        return [
            'q' => $clean['q'] ?? null,
            'status' => $clean['status'] ?? null,
            'from' => $clean['from'] ?? null,
            'to' => $clean['to'] ?? null,
        ];
    }

    /** @param array{q: ?string, status: ?string, from: ?string, to: ?string} $f */
    private function filtered(array $f): Builder
    {
        return Order::query()
            ->search($f['q'])
            ->status($f['status'])
            // Range comparisons preserve B-Tree index usage on `placed_at` (unlike whereDate).
            ->when($f['from'], fn (Builder $q, string $d) => $q->where('placed_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($f['to'], fn (Builder $q, string $d) => $q->where('placed_at', '<=', Carbon::parse($d)->endOfDay()));
    }
}
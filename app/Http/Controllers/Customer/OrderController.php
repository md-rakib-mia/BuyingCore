<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelOrderRequest;
use App\Http\Requests\Customer\PlaceOrderRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\DocumentService;
use App\Services\Notifier;
use App\Services\OrderService;
use App\Support\MailOutcome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Customer orders. Every lookup goes through Order::forCustomer(), so another customer's order
 * number simply does not exist for this user (404, not 403, which would confirm it exists).
 */
class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        $orders = Order::query()->forCustomer($request->user())->with('items')
            ->when(is_string($status) && in_array($status, Order::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(10)->withQueryString();

        return view('customer.orders.index', ['orders' => $orders, 'status' => $status, 'statuses' => Order::LABELS]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Order::class);

        $products = Product::query()->listed()->withStock()->with('category')
            ->whereHas('category', fn ($q) => $q->active())->orderBy('name')->get()
            ->filter(fn (Product $p) => $p->isOrderable())->values();

        $selected = (int) $request->query('product');

        return view('customer.orders.create', [
            'products' => $products,
            'selectedId' => $products->contains('id', $selected) ? $selected : null,
            'moq' => Setting::moq(),
            'moqMessage' => OrderService::moqMessage(),
            'user' => $request->user(),
        ]);
    }

    public function store(PlaceOrderRequest $request, OrderService $orders, Notifier $notifier): RedirectResponse
    {
        $order = $orders->place($request->user(), $request->validated());

        $outcome = $notifier->orderPlaced($order);

        return redirect()->route('customer.orders.slip', ['orderNumber' => $order->order_number])
            ->with('success', "Order {$order->order_number} placed."
                .($outcome === MailOutcome::Failed ? ' We could not email the confirmation, but the order is saved.' : ' A confirmation email was '.$outcome->label().'.'));
    }

    public function show(Request $request, string $orderNumber): View
    {
        $order = $this->find($request, $orderNumber, ['items', 'deliveries', 'invoices' => fn ($q) => $q->where('status', '!=', 'draft')]);

        $this->authorize('view', $order);

        return view('customer.orders.show', [
            'order' => $order,
            'timeline' => Order::TIMELINE,
            'canCancel' => $request->user()->can('cancelOwn', $order),
        ]);
    }

    /** Printable HTML confirmation slip. */
    public function slip(Request $request, string $orderNumber, DocumentService $documents): View
    {
        $order = $this->find($request, $orderNumber);
        $this->authorize('view', $order);

        return view('documents.order-slip', $documents->orderSlip($order));
    }

    public function slipPdf(Request $request, string $orderNumber, DocumentService $documents): Response
    {
        $order = $this->find($request, $orderNumber);
        $this->authorize('view', $order);

        return $documents->pdfResponse(
            $documents->pdf('documents.order-slip', $documents->orderSlip($order, true)),
            'order-slip-'.$order->order_number
        );
    }

    public function cancel(CancelOrderRequest $request, string $orderNumber, OrderService $orders): RedirectResponse
    {
        $order = $this->find($request, $orderNumber);
        $this->authorize('cancelOwn', $order);

        $orders->cancel($order, $request->user(), $request->validated('reason'));

        return redirect()->route('customer.orders.show', ['orderNumber' => $order->order_number])
            ->with('success', 'Your order was cancelled.');
    }

    /** @param  array<int|string, mixed>  $with */
    private function find(Request $request, string $orderNumber, array $with = ['items']): Order
    {
        return Order::query()->forCustomer($request->user())->where('order_number', $orderNumber)->with($with)->firstOrFail();
    }
}

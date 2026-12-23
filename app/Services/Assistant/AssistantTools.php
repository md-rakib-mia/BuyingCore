<?php

namespace App\Services\Assistant;

use App\Models\Delivery;
use App\Models\FollowUpTask;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * The complete, fixed list of things the assistant may do. Every tool is a plain PHP method that
 * reads data through ownership-scoped Eloquent queries; the model can never run SQL, pick a user, or
 * call anything that is not listed in definitions().
 *
 * Security rules enforced here, in code (not in the prompt):
 *  - The acting user always comes from the server-side session and is passed in by the caller.
 *  - Customer tools are limited to rows that belong to that customer (see the forCustomer scopes).
 *  - Admin tools are refused for customers and for staff without the matching permission.
 *  - Results carry only the minimum needed fields; free-text fields written by people (notes,
 *    specifications, messages, descriptions) are never returned, which removes the main route for
 *    stored prompt-injection text to reach the model.
 */
class AssistantTools
{
    public const LIST_LIMIT = 10;

    private const ORDER_NO = '/^[A-Za-z0-9._\/ -]{1,60}$/';

    public function __construct(private readonly OrderService $orders)
    {
    }

    /**
     * Tool catalogue. "audience" is customer or admin; "any_of" lists permissions of which the user
     * needs at least one (admin tools only).
     *
     * @return array<string, array{description: string, parameters: array<string, mixed>, audience: string, any_of?: array<int, string>}>
     */
    public function catalogue(): array
    {
        $orderNo = ['type' => 'string', 'description' => 'Order number such as BC-2026-00001.'];
        $statusEnum = ['type' => 'string', 'enum' => Order::STATUSES, 'description' => 'Order status.'];

        return [
            'get_order_status' => [
                'audience' => 'customer',
                'description' => 'Status, progress and deliveries of one of the signed-in customer\'s own orders.',
                'parameters' => ['type' => 'object', 'properties' => ['order_no' => $orderNo], 'required' => ['order_no']],
            ],
            'list_my_orders' => [
                'audience' => 'customer',
                'description' => 'The signed-in customer\'s most recent orders, optionally filtered by status.',
                'parameters' => ['type' => 'object', 'properties' => ['status' => $statusEnum]],
            ],
            'track_delivery' => [
                'audience' => 'customer',
                'description' => 'Delivery tracking for the signed-in customer, by tracking code or order number.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'tracking_id_or_order_no' => ['type' => 'string', 'description' => 'A tracking code or an order number.'],
                ], 'required' => ['tracking_id_or_order_no']],
            ],
            'get_invoice_summary' => [
                'audience' => 'customer',
                'description' => 'Invoices, totals, payments and balance for one of the signed-in customer\'s own orders.',
                'parameters' => ['type' => 'object', 'properties' => ['order_no' => $orderNo], 'required' => ['order_no']],
            ],

            'dashboard_summary' => [
                'audience' => 'admin',
                'any_of' => ['orders', 'invoices', 'deliveries'],
                'description' => 'Headline counts for the admin dashboard (only the sections the user may see).',
                'parameters' => ['type' => 'object', 'properties' => new \stdClass],
            ],
            'pending_invoices' => [
                'audience' => 'admin',
                'any_of' => ['invoices'],
                'description' => 'Issued invoices that still have an outstanding balance.',
                'parameters' => ['type' => 'object', 'properties' => new \stdClass],
            ],
            'delayed_deliveries' => [
                'audience' => 'admin',
                'any_of' => ['deliveries'],
                'description' => 'Deliveries marked delayed or past their expected date.',
                'parameters' => ['type' => 'object', 'properties' => new \stdClass],
            ],
            'orders_by_status' => [
                'audience' => 'admin',
                'any_of' => ['orders'],
                'description' => 'Orders in a given status, placed within a period.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'status' => $statusEnum,
                    'period' => ['type' => 'string', 'enum' => ['today', 'week', 'month', 'all']],
                ], 'required' => ['status']],
            ],
            'customer_orders' => [
                'audience' => 'admin',
                'any_of' => ['orders'],
                'description' => 'Recent orders of customers whose name contains the given text.',
                'parameters' => ['type' => 'object', 'properties' => [
                    'customer_name' => ['type' => 'string', 'description' => 'At least 2 characters of the customer name.'],
                ], 'required' => ['customer_name']],
            ],
            'followup_summary' => [
                'audience' => 'admin',
                'any_of' => ['orders', 'invoices'],
                'description' => 'Progress, billing state and open follow-up tasks of one order.',
                'parameters' => ['type' => 'object', 'properties' => ['order_no' => $orderNo], 'required' => ['order_no']],
            ],
        ];
    }

    public function isAllowed(User $user, string $tool): bool
    {
        $definition = $this->catalogue()[$tool] ?? null;

        if ($definition === null || ! $user->is_active) {
            return false;
        }

        if ($definition['audience'] === 'customer') {
            return $user->isCustomer();
        }

        if (! $user->isPrivileged()) {
            return false;
        }

        foreach ($definition['any_of'] ?? [] as $permission) {
            if ($user->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tool definitions to send to the model: only what this user may call.
     *
     * @return array<int, array{name: string, description: string, parameters: array<string, mixed>}>
     */
    public function definitionsFor(User $user): array
    {
        $out = [];

        foreach ($this->catalogue() as $name => $definition) {
            if ($this->isAllowed($user, $name)) {
                $out[] = ['name' => $name, 'description' => $definition['description'], 'parameters' => $definition['parameters']];
            }
        }

        return $out;
    }

    /**
     * Run one tool for $user. Unknown tools, forbidden tools and bad arguments return an error
     * array; nothing here throws to the model.
     *
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function execute(User $user, string $tool, array $args): array
    {
        if (! $this->isAllowed($user, $tool)) {
            return ['error' => 'This request is not available for your account.'];
        }

        return match ($tool) {
            'get_order_status' => $this->getOrderStatus($user, $args),
            'list_my_orders' => $this->listMyOrders($user, $args),
            'track_delivery' => $this->trackDelivery($user, $args),
            'get_invoice_summary' => $this->getInvoiceSummary($user, $args),
            'dashboard_summary' => $this->dashboardSummary($user),
            'pending_invoices' => $this->pendingInvoices(),
            'delayed_deliveries' => $this->delayedDeliveries(),
            'orders_by_status' => $this->ordersByStatus($args),
            'customer_orders' => $this->customerOrders($args),
            'followup_summary' => $this->followupSummary($args),
            default => ['error' => 'Unknown request.'],
        };
    }

    // ----- Customer tools (every query is scoped to the signed-in customer) -----

    private function getOrderStatus(User $user, array $args): array
    {
        $number = $this->orderNumber($args['order_no'] ?? null);

        if ($number === null) {
            return ['error' => 'Please give an order number such as BC-2026-00001.'];
        }

        $order = Order::query()->forCustomer($user)->where('order_number', $number)->with(['items', 'deliveries'])->first();

        if ($order === null) {
            return ['found' => false, 'message' => 'No order with that number was found on your account.'];
        }

        return ['found' => true] + $this->orderCard($order) + [
            'deliveries' => $order->deliveries->map(fn (Delivery $d) => $this->deliveryCard($d))->values()->all(),
        ];
    }

    private function listMyOrders(User $user, array $args): array
    {
        $status = $args['status'] ?? null;

        if ($status !== null && ! in_array($status, Order::STATUSES, true)) {
            return ['error' => 'Unknown order status.'];
        }

        $orders = Order::query()->forCustomer($user)->with('items')
            ->when($status !== null, fn (Builder $q) => $q->where('status', $status))
            ->latest('id')->limit(self::LIST_LIMIT)->get();

        return [
            'count' => $orders->count(),
            'orders' => $orders->map(fn (Order $o) => $this->orderCard($o))->values()->all(),
        ];
    }

    private function trackDelivery(User $user, array $args): array
    {
        $raw = $this->token($args['tracking_id_or_order_no'] ?? null);

        if ($raw === null) {
            return ['error' => 'Please give a tracking code or an order number.'];
        }

        $deliveries = Delivery::query()->forCustomer($user)
            ->where(function (Builder $q) use ($raw) {
                $q->where('tracking_code', $raw)
                    ->orWhereHas('order', fn (Builder $o) => $o->where('order_number', mb_strtoupper($raw)));
            })
            ->with('order:id,order_number')->latest('id')->limit(self::LIST_LIMIT)->get();

        if ($deliveries->isEmpty()) {
            return ['found' => false, 'message' => 'No delivery was found for that code on your account.'];
        }

        return [
            'found' => true,
            'deliveries' => $deliveries->map(fn (Delivery $d) => $this->deliveryCard($d) + ['order_number' => $d->order->order_number])->values()->all(),
        ];
    }

    private function getInvoiceSummary(User $user, array $args): array
    {
        $number = $this->orderNumber($args['order_no'] ?? null);

        if ($number === null) {
            return ['error' => 'Please give an order number such as BC-2026-00001.'];
        }

        $order = Order::query()->forCustomer($user)->where('order_number', $number)->first();

        if ($order === null) {
            return ['found' => false, 'message' => 'No order with that number was found on your account.'];
        }

        // Drafts are internal and never shown to customers.
        $invoices = Invoice::query()->forCustomer($user)->where('order_id', $order->id)
            ->where('status', '!=', Invoice::STATUS_DRAFT)->orderBy('id')->get();

        return [
            'found' => true,
            'order_number' => $order->order_number,
            'invoices' => $invoices->map(fn (Invoice $i) => $this->invoiceCard($i))->values()->all(),
            'message' => $invoices->isEmpty() ? 'No invoice has been issued for this order yet.' : null,
        ];
    }

    // ----- Admin tools (permission-checked in isAllowed; read-only) -----

    private function dashboardSummary(User $user): array
    {
        $out = [];

        if ($user->hasPermission('orders')) {
            $out['orders_by_status'] = Order::query()->selectRaw('status, COUNT(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status')->all();
        }

        if ($user->hasPermission('deliveries')) {
            $out['delayed_deliveries'] = Delivery::query()->delayed()->count();
        }

        if ($user->hasPermission('invoices')) {
            $outstanding = Invoice::query()->outstanding()->get(['total', 'amount_paid']);
            $sum = '0.00';

            foreach ($outstanding as $invoice) {
                $sum = Money::add($sum, Money::sub($invoice->total, $invoice->amount_paid));
            }

            $out['outstanding_invoices'] = $outstanding->count();
            $out['outstanding_amount'] = Money::format($sum);
            $out['overdue_invoices'] = Invoice::query()->overdue()->count();
        }

        return $out;
    }

    private function pendingInvoices(): array
    {
        $invoices = Invoice::query()->outstanding()->with('customer:id,name')->orderBy('due_date')->limit(self::LIST_LIMIT)->get();

        return [
            'total_outstanding_invoices' => Invoice::query()->outstanding()->count(),
            'shown' => $invoices->count(),
            'invoices' => $invoices->map(fn (Invoice $i) => $this->invoiceCard($i) + ['customer' => $this->clean($i->customer?->name, 80)])->values()->all(),
        ];
    }

    private function delayedDeliveries(): array
    {
        $deliveries = Delivery::query()->delayed()->with('order:id,order_number')->orderBy('expected_delivery_date')->limit(self::LIST_LIMIT)->get();

        return [
            'total_delayed' => Delivery::query()->delayed()->count(),
            'shown' => $deliveries->count(),
            'deliveries' => $deliveries->map(fn (Delivery $d) => $this->deliveryCard($d) + ['order_number' => $d->order?->order_number])->values()->all(),
        ];
    }

    private function ordersByStatus(array $args): array
    {
        $status = $args['status'] ?? null;
        $period = $args['period'] ?? 'all';

        if (! in_array($status, Order::STATUSES, true) || ! in_array($period, ['today', 'week', 'month', 'all'], true)) {
            return ['error' => 'Unknown status or period.'];
        }

        $query = Order::query()->where('status', $status)->when(
            $period !== 'all',
            fn (Builder $q) => $q->where('placed_at', '>=', match ($period) {
                'today' => now()->startOfDay(),
                'week' => now()->startOfWeek(),
                default => now()->startOfMonth(),
            })
        );

        return [
            'status' => Order::LABELS[$status],
            'period' => $period,
            'count' => (clone $query)->count(),
            'orders' => $query->with('items')->latest('id')->limit(self::LIST_LIMIT)->get()
                ->map(fn (Order $o) => $this->orderCard($o) + ['customer' => $this->clean($o->customer_name, 80)])->values()->all(),
        ];
    }

    private function customerOrders(array $args): array
    {
        $name = $this->clean($args['customer_name'] ?? null, 60);

        if ($name === null || mb_strlen($name) < 2) {
            return ['error' => 'Please give at least 2 characters of the customer name.'];
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $name).'%';

        $customers = User::query()->customers()->where('name', 'like', $like)->orderBy('name')->limit(3)->get(['id', 'name']);

        if ($customers->isEmpty()) {
            return ['found' => false, 'message' => 'No customer matches that name.'];
        }

        return [
            'found' => true,
            'customers' => $customers->map(function (User $c) {
                $orders = Order::query()->where('customer_id', $c->id)->with('items')->latest('id')->limit(5)->get();

                return [
                    'name' => $this->clean($c->name, 80),
                    'total_orders' => Order::query()->where('customer_id', $c->id)->count(),
                    'recent_orders' => $orders->map(fn (Order $o) => $this->orderCard($o))->values()->all(),
                ];
            })->values()->all(),
        ];
    }

    private function followupSummary(array $args): array
    {
        $number = $this->orderNumber($args['order_no'] ?? null);

        if ($number === null) {
            return ['error' => 'Please give an order number such as BC-2026-00001.'];
        }

        $order = Order::query()->where('order_number', $number)->with('items')->first();

        if ($order === null) {
            return ['found' => false, 'message' => 'No order with that number exists.'];
        }

        $facts = $this->orders->progressFacts($order);
        $invoices = Invoice::query()->where('order_id', $order->id)->where('status', '!=', Invoice::STATUS_CANCELLED)->get();
        $tasks = FollowUpTask::query()->where('order_id', $order->id)->open()->orderBy('due_date')->limit(5)->get();

        return ['found' => true] + $this->orderCard($order) + [
            'production_complete' => $facts['production_complete'],
            'fully_dispatched' => $facts['fully_dispatched'],
            'delivery_complete' => $facts['delivery_complete'],
            'live_invoices' => $invoices->map(fn (Invoice $i) => $this->invoiceCard($i))->values()->all(),
            'open_tasks' => $tasks->map(fn (FollowUpTask $t) => [
                'title' => $this->clean($t->title, 80),
                'due_date' => $t->due_date?->format('d M Y'),
            ])->values()->all(),
        ];
    }

    // ----- Shapers: the only fields that ever leave the system -----

    /** @return array<string, mixed> */
    private function orderCard(Order $order): array
    {
        return [
            'order_number' => $order->order_number,
            'status' => $order->statusLabel(),
            'placed_on' => $order->placed_at?->format('d M Y'),
            'requested_date' => $order->requested_date?->format('d M Y'),
            'total_quantity' => $order->totalQuantity(),
            'total_amount' => Money::format($order->totalAmount()),
        ];
    }

    /** @return array<string, mixed> */
    private function deliveryCard(Delivery $delivery): array
    {
        return [
            'challan_number' => $delivery->challan_number,
            'status' => $delivery->statusLabel(),
            'courier' => $delivery->courier,
            'tracking_code' => $delivery->tracking_code,
            'expected_delivery_date' => $delivery->expected_delivery_date?->format('d M Y'),
            'quantity' => $delivery->delivery_quantity,
        ];
    }

    /** @return array<string, mixed> */
    private function invoiceCard(Invoice $invoice): array
    {
        return [
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status,
            'payment_status' => $invoice->payment_status,
            'total' => Money::format($invoice->total),
            'paid' => Money::format($invoice->amount_paid),
            'balance' => Money::format($invoice->balance()),
            'due_date' => $invoice->due_date?->format('d M Y'),
            'overdue' => $invoice->isOverdue(),
        ];
    }

    // ----- Argument hygiene -----

    private function orderNumber(mixed $value): ?string
    {
        $token = $this->token($value);

        return $token === null ? null : mb_strtoupper($token);
    }

    private function token(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return preg_match(self::ORDER_NO, $value) === 1 ? $value : null;
    }

    /** Strips control characters and newlines and caps the length of any text that came from a person. */
    private function clean(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $value) ?? '');

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}

<?php

namespace App\Services\Assistant;

use App\Models\Order;
use App\Models\User;

/**
 * Keyword-based answers for the common questions, used when the AI provider is disabled, not
 * configured, or failing. It calls the SAME AssistantTools::execute() as the AI path, so it applies
 * identical authorization and ownership rules; it never reads the database itself.
 *
 * Understands English plus common Bangla and Banglish keywords. Replies are in English.
 */
class AssistantFallback
{
    private const ORDER_NO = '/\bBC-\d{4}-\d{3,}\b/i';

    private const INVOICE_WORDS = ['invoice', 'bill', 'payment', 'paid', 'balance', 'ইনভয়েস', 'বিল', 'পেমেন্ট', 'বাকি', 'baki', 'taka'];
    private const TRACK_WORDS = ['track', 'delivery', 'courier', 'shipment', 'dispatch', 'where', 'kothay', 'koi', 'ট্র্যাক', 'ট্রাক', 'ডেলিভারি', 'কুরিয়ার', 'কোথায়'];
    private const STATUS_WORDS = ['status', 'order', 'অর্ডার', 'স্ট্যাটাস', 'অবস্থা', 'obostha'];

    public function __construct(private readonly AssistantTools $tools)
    {
    }

    /**
     * @return array{text: string, tools: array<int, string>}
     */
    public function answer(User $user, string $message): array
    {
        $text = mb_strtolower($message);
        $orderNo = preg_match(self::ORDER_NO, $message, $m) === 1 ? mb_strtoupper($m[0]) : null;

        return $user->isCustomer()
            ? $this->customerIntent($user, $text, $message, $orderNo)
            : $this->adminIntent($user, $text, $orderNo);
    }

    // ----- Customer -----

    private function customerIntent(User $user, string $text, string $original, ?string $orderNo): array
    {
        if ($this->has($text, self::INVOICE_WORDS)) {
            if ($orderNo === null) {
                return $this->say('Which order is the invoice for? Please include the order number, for example BC-2026-00001.');
            }

            return $this->run($user, 'get_invoice_summary', ['order_no' => $orderNo], fn (array $r) => $this->formatInvoices($r));
        }

        if ($this->has($text, self::TRACK_WORDS)) {
            $token = $orderNo ?? $this->trackingToken($original);

            if ($token === null) {
                return $this->say('Please send your tracking code or order number so I can look up the delivery.');
            }

            return $this->run($user, 'track_delivery', ['tracking_id_or_order_no' => $token], fn (array $r) => $this->formatDeliveries($r));
        }

        if ($orderNo !== null) {
            return $this->run($user, 'get_order_status', ['order_no' => $orderNo], fn (array $r) => $this->formatOrder($r));
        }

        if ($this->has($text, self::STATUS_WORDS)) {
            return $this->run($user, 'list_my_orders', [], fn (array $r) => $this->formatOrderList($r));
        }

        return $this->help($user);
    }

    // ----- Admin -----

    private function adminIntent(User $user, string $text, ?string $orderNo): array
    {
        if ($orderNo !== null) {
            return $this->run($user, 'followup_summary', ['order_no' => $orderNo], fn (array $r) => $this->formatFollowup($r));
        }

        if (str_contains($text, 'delay') || str_contains($text, 'late')) {
            return $this->run($user, 'delayed_deliveries', [], fn (array $r) => $this->formatDelayed($r));
        }

        if ($this->has($text, ['pending invoice', 'unpaid', 'outstanding', 'overdue', 'due', 'invoice'])) {
            return $this->run($user, 'pending_invoices', [], fn (array $r) => $this->formatPendingInvoices($r));
        }

        foreach (Order::STATUSES as $status) {
            if (str_contains($text, str_replace('_', ' ', $status)) || str_contains($text, $status)) {
                $period = str_contains($text, 'today') ? 'today' : (str_contains($text, 'week') ? 'week' : (str_contains($text, 'month') ? 'month' : 'all'));

                return $this->run($user, 'orders_by_status', ['status' => $status, 'period' => $period], fn (array $r) => $this->formatByStatus($r));
            }
        }

        if ($this->has($text, ['dashboard', 'summary', 'overview', 'today'])) {
            return $this->run($user, 'dashboard_summary', [], fn (array $r) => $this->formatDashboard($r));
        }

        return $this->help($user);
    }

    // ----- Plumbing -----

    /**
     * @param  array<string, mixed>  $args
     * @return array{text: string, tools: array<int, string>}
     */
    private function run(User $user, string $tool, array $args, callable $format): array
    {
        $result = $this->tools->execute($user, $tool, $args);

        if (isset($result['error'])) {
            return ['text' => (string) $result['error'], 'tools' => [$tool]];
        }

        return ['text' => $format($result), 'tools' => [$tool]];
    }

    /** @return array{text: string, tools: array<int, string>} */
    private function say(string $text): array
    {
        return ['text' => $text, 'tools' => []];
    }

    /** @return array{text: string, tools: array<int, string>} */
    private function help(User $user): array
    {
        return $this->say($user->isCustomer()
            ? 'I can help with: the status of an order (include its number, e.g. BC-2026-00001), your recent orders, delivery tracking (send a tracking code or order number), and your invoices.'
            : 'I can help with: delayed deliveries, pending invoices, orders by status (e.g. "ready orders this week"), a dashboard summary, and a follow-up summary for an order number.');
    }

    /** @param  array<int, string>  $words */
    private function has(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (str_contains($text, $word)) {
                return true;
            }
        }

        return false;
    }

    private function trackingToken(string $message): ?string
    {
        if (preg_match_all('/[A-Za-z0-9][A-Za-z0-9._\/-]{4,59}/', $message, $matches) === 0) {
            return null;
        }

        foreach ($matches[0] as $candidate) {
            if (preg_match('/\d/', $candidate) === 1) {
                return $candidate;
            }
        }

        return null;
    }

    // ----- Formatters (plain text) -----

    /** @param  array<string, mixed>  $r */
    private function formatOrder(array $r): string
    {
        if (! ($r['found'] ?? false)) {
            return (string) $r['message'];
        }

        $line = "Order {$r['order_number']} is {$r['status']}. Quantity: {$r['total_quantity']}, total {$r['total_amount']}.";

        foreach ($r['deliveries'] ?? [] as $d) {
            $line .= "\nDelivery {$d['challan_number']}: {$d['status']}".($d['tracking_code'] ? " (tracking {$d['tracking_code']})" : '').'.';
        }

        return $line;
    }

    /** @param  array<string, mixed>  $r */
    private function formatOrderList(array $r): string
    {
        if (($r['count'] ?? 0) === 0) {
            return 'You have no orders yet.';
        }

        return "Your latest orders:\n".implode("\n", array_map(
            fn (array $o) => "- {$o['order_number']}: {$o['status']}, {$o['total_quantity']} pcs, {$o['total_amount']}",
            $r['orders']
        ));
    }

    /** @param  array<string, mixed>  $r */
    private function formatDeliveries(array $r): string
    {
        if (! ($r['found'] ?? false)) {
            return (string) $r['message'];
        }

        return implode("\n", array_map(
            fn (array $d) => "Order {$d['order_number']}, delivery {$d['challan_number']}: {$d['status']}"
                .($d['courier'] ? " via {$d['courier']}" : '')
                .($d['tracking_code'] ? ", tracking {$d['tracking_code']}" : '')
                .($d['expected_delivery_date'] ? ", expected {$d['expected_delivery_date']}" : '').'.',
            $r['deliveries']
        ));
    }

    /** @param  array<string, mixed>  $r */
    private function formatInvoices(array $r): string
    {
        if (! ($r['found'] ?? false)) {
            return (string) $r['message'];
        }

        if (empty($r['invoices'])) {
            return (string) ($r['message'] ?? 'No invoice has been issued for this order yet.');
        }

        return implode("\n", array_map(
            fn (array $i) => "Invoice {$i['invoice_number']}: total {$i['total']}, paid {$i['paid']}, balance {$i['balance']}"
                .($i['due_date'] ? ", due {$i['due_date']}" : '').($i['overdue'] ? ' (overdue)' : '').'.',
            $r['invoices']
        ));
    }

    /** @param  array<string, mixed>  $r */
    private function formatFollowup(array $r): string
    {
        if (! ($r['found'] ?? false)) {
            return (string) $r['message'];
        }

        $text = "Order {$r['order_number']} is {$r['status']}. Production complete: ".($r['production_complete'] ? 'yes' : 'no')
            .'; fully dispatched: '.($r['fully_dispatched'] ? 'yes' : 'no').'; delivered: '.($r['delivery_complete'] ? 'yes' : 'no').'.';

        foreach ($r['live_invoices'] as $i) {
            $text .= "\nInvoice {$i['invoice_number']}: balance {$i['balance']}.";
        }

        foreach ($r['open_tasks'] as $t) {
            $text .= "\nOpen task: {$t['title']}".($t['due_date'] ? " (due {$t['due_date']})" : '').'.';
        }

        return $text;
    }

    /** @param  array<string, mixed>  $r */
    private function formatDelayed(array $r): string
    {
        if (($r['total_delayed'] ?? 0) === 0) {
            return 'No deliveries are delayed.';
        }

        return "{$r['total_delayed']} delayed deliveries (showing {$r['shown']}):\n".implode("\n", array_map(
            fn (array $d) => "- {$d['order_number']} / {$d['challan_number']}: {$d['status']}".($d['expected_delivery_date'] ? ", expected {$d['expected_delivery_date']}" : ''),
            $r['deliveries']
        ));
    }

    /** @param  array<string, mixed>  $r */
    private function formatPendingInvoices(array $r): string
    {
        if (($r['total_outstanding_invoices'] ?? 0) === 0) {
            return 'There are no invoices with an outstanding balance.';
        }

        return "{$r['total_outstanding_invoices']} invoices have an outstanding balance (showing {$r['shown']}):\n".implode("\n", array_map(
            fn (array $i) => "- {$i['invoice_number']} ({$i['customer']}): balance {$i['balance']}".($i['due_date'] ? ", due {$i['due_date']}" : '').($i['overdue'] ? ' (overdue)' : ''),
            $r['invoices']
        ));
    }

    /** @param  array<string, mixed>  $r */
    private function formatByStatus(array $r): string
    {
        if (($r['count'] ?? 0) === 0) {
            return "No {$r['status']} orders for this period.";
        }

        return "{$r['count']} {$r['status']} orders (period: {$r['period']}), latest:\n".implode("\n", array_map(
            fn (array $o) => "- {$o['order_number']} ({$o['customer']}): {$o['total_quantity']} pcs",
            $r['orders']
        ));
    }

    /** @param  array<string, mixed>  $r */
    private function formatDashboard(array $r): string
    {
        $lines = [];

        foreach ($r['orders_by_status'] ?? [] as $status => $count) {
            $lines[] = '- '.(Order::LABELS[$status] ?? $status).": {$count}";
        }

        if (isset($r['delayed_deliveries'])) {
            $lines[] = "- Delayed deliveries: {$r['delayed_deliveries']}";
        }

        if (isset($r['outstanding_invoices'])) {
            $lines[] = "- Outstanding invoices: {$r['outstanding_invoices']} ({$r['outstanding_amount']}), overdue: {$r['overdue_invoices']}";
        }

        return $lines === [] ? 'No dashboard data is available for your account.' : "Dashboard summary:\n".implode("\n", $lines);
    }
}

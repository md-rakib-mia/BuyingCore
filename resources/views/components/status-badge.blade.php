@props(['status', 'type' => 'order'])

@php
    $maps = [
        'order' => [
            'placed' => ['secondary', 'Placed'],
            'in_production' => ['info', 'In Production'],
            'ready' => ['primary', 'Ready'],
            'dispatched' => ['warning', 'Dispatched'],
            'delivered' => ['success', 'Delivered'],
            'cancelled' => ['danger', 'Cancelled'],
        ],
        'delivery' => [
            'pending_dispatch' => ['secondary', 'Pending Dispatch'],
            'in_transit' => ['info', 'In Transit'],
            'out_for_delivery' => ['warning', 'Out for Delivery'],
            'delivered' => ['success', 'Delivered'],
            'delayed' => ['danger', 'Delayed'],
        ],
        'invoice' => [
            'draft' => ['secondary', 'Draft'],
            'issued' => ['primary', 'Issued'],
            'cancelled' => ['danger', 'Cancelled'],
        ],
        'payment' => [
            'unpaid' => ['danger', 'Unpaid'],
            'partial' => ['warning', 'Partially Paid'],
            'paid' => ['success', 'Paid'],
            'overdue' => ['danger', 'Overdue'],
        ],
    ];

    [$variant, $label] = $maps[$type][$status] ?? ['secondary', ucwords(str_replace('_', ' ', (string) $status))];
    $textDark = in_array($variant, ['warning', 'info'], true) ? 'text-dark' : '';
@endphp

<span {{ $attributes->merge(['class' => "badge text-bg-{$variant} {$textDark}"]) }}>{{ $label }}</span>

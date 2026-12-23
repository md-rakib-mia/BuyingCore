@php
    $variant = $variant ?? 'secondary';
    $dark = in_array($variant, ['warning', 'info', 'light'], true) ? 'text-dark' : '';
@endphp
<span class="badge text-bg-{{ $variant }} {{ $dark }}">{{ $text }}</span>

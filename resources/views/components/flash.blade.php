@php
    $flashes = [
        'success' => 'success',
        'error' => 'danger',
        'warning' => 'warning',
        'info' => 'info',
        'status' => 'success',
    ];
@endphp

@foreach ($flashes as $key => $variant)
    @if (session()->has($key))
        <div class="alert alert-{{ $variant }} alert-dismissible fade show" role="{{ in_array($variant, ['danger', 'warning'], true) ? 'alert' : 'status' }}" @if ($variant === 'success') data-autodismiss="8000" @endif>
            {{ session($key) }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
@endforeach

@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        <div class="fw-semibold mb-1">Please check the form and try again.</div>
        <ul class="mb-0 ps-3">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif

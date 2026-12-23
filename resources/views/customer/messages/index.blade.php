@extends('layouts.app')

@section('title', 'Messages')

@section('content')
    <div class="mb-3">
        <h1 class="h3 mb-0">Messages</h1>
        <p class="text-muted mb-0">Chat with our team about your orders, invoices or deliveries.</p>
    </div>

    <div class="bc-card p-3">
        <div id="chat" class="bc-chat mb-3"
             data-poll-url="{{ route('customer.messages.poll') }}"
             data-last-id="{{ $lastId }}"
             data-interval="8000">
            @forelse ($thread as $message)
                <div class="bc-msg {{ $message->from_customer ? 'mine' : 'theirs' }}" data-id="{{ $message->id }}">{{ $message->body }}<span class="at">{{ $message->created_at?->timezone('Asia/Dhaka')->format('d M Y, H:i') }}</span></div>
            @empty
                <p id="chat-empty" class="text-muted text-center mb-0">No messages yet. Write to us below.</p>
            @endforelse
        </div>

        <div id="chat-error" class="alert alert-danger py-2 d-none" role="alert"></div>

        <form id="chat-form" method="POST" action="{{ route('customer.messages.store') }}">
            @csrf
            <label for="body" class="form-label visually-hidden">Your message</label>
            <textarea id="body" name="body" rows="3" maxlength="2000" required
                      class="form-control mb-2 @error('body') is-invalid @enderror"
                      placeholder="Write your message">{{ old('body') }}</textarea>
            @error('body')
                <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
            @enderror
            <div class="d-flex justify-content-between align-items-center">
                <span class="small text-muted">Up to 2000 characters.</span>
                <button type="submit" class="btn btn-primary">Send</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/chat.js') }}" nonce="{{ $cspNonce }}"></script>
@endpush

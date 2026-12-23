@extends('layouts.admin')

@section('title', 'Chat with '.$customer->name)
@section('heading', 'Messages: '.$customer->name)

@section('content')
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <a href="{{ route('admin.messages.index') }}" class="btn btn-sm btn-outline-secondary">Back to inbox</a>
        @can('viewCustomer', $customer)
            <a href="{{ route('admin.customers.show', $customer) }}" class="btn btn-sm btn-outline-primary">Customer profile</a>
        @endcan
        <span class="text-muted small">{{ $customer->email }}</span>
    </div>

    <div class="bc-card p-3">
        <div id="chat" class="bc-chat mb-3"
             data-poll-url="{{ route('admin.messages.poll', $customer) }}"
             data-last-id="{{ $lastId }}"
             data-interval="8000">
            @forelse ($thread as $message)
                <div class="bc-msg {{ $message->from_customer ? 'theirs' : 'mine' }}" data-id="{{ $message->id }}">{{ $message->body }}<span class="at">{{ $message->created_at?->timezone('Asia/Dhaka')->format('d M Y, H:i') }}</span></div>
            @empty
                <p id="chat-empty" class="text-muted text-center mb-0">No messages yet.</p>
            @endforelse
        </div>

        <div id="chat-error" class="alert alert-danger py-2 d-none" role="alert"></div>

        <form id="chat-form" method="POST" action="{{ route('admin.messages.reply', $customer) }}">
            @csrf
            <label for="body" class="form-label visually-hidden">Your reply</label>
            <textarea id="body" name="body" rows="3" maxlength="2000" required
                      class="form-control mb-2 @error('body') is-invalid @enderror"
                      placeholder="Write a reply to {{ $customer->name }}">{{ old('body') }}</textarea>
            @error('body')
                <div class="invalid-feedback d-block mb-2">{{ $message }}</div>
            @enderror
            <div class="d-flex justify-content-between align-items-center">
                <span class="small text-muted">Up to 2000 characters.</span>
                <button type="submit" class="btn btn-primary">Send reply</button>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/chat.js') }}" nonce="{{ $cspNonce }}"></script>
@endpush

@can('use-assistant')
    @php
        $isStaffUser = auth()->user()->isPrivileged();
        $greeting = $isStaffUser
            ? 'Hello! Ask me about orders, deliveries, invoices or follow-ups. I can only read data you are allowed to see.'
            : 'Hello! Ask me about your orders, delivery status or invoices. I can only see your own account.';
    @endphp

    <div id="assistant"
         data-ask-url="{{ route('assistant.ask') }}"
         data-latest-url="{{ route('assistant.latest') }}"
         data-history-url="{{ str_replace('/conversations/0', '/conversations/__ID__', route('assistant.history', 0)) }}"
         data-greeting="{{ $greeting }}">
        <button type="button" id="assistant-toggle" class="btn btn-primary bc-assistant-btn shadow"
                aria-expanded="false" aria-controls="assistant-panel">Ask assistant</button>

        <section id="assistant-panel" class="bc-assistant-panel shadow" aria-label="BuyingCore assistant">
            <header>
                <span class="fw-semibold">BuyingCore Assistant</span>
                <button type="button" id="assistant-close" class="btn-close btn-close-white" aria-label="Close assistant"></button>
            </header>
            <div id="assistant-log" class="bc-assistant-log" aria-live="polite"></div>
            <form id="assistant-form" autocomplete="off">
                <input type="text" id="assistant-input" class="form-control form-control-sm" maxlength="500"
                       placeholder="Type your question" aria-label="Your question" required>
                <button type="submit" class="btn btn-primary btn-sm">Send</button>
            </form>
        </section>
    </div>
    <script src="{{ asset('js/assistant.js') }}" nonce="{{ $cspNonce ?? '' }}" defer></script>
@endcan

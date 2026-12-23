/* Floating chat widget for the AI assistant. The server decides what the assistant may answer;
   this file only sends the question and shows the reply (as plain text). */
(function () {
    'use strict';

    var root = document.getElementById('assistant');
    if (!root) { return; }

    var button = document.getElementById('assistant-toggle');
    var panel = document.getElementById('assistant-panel');
    var log = document.getElementById('assistant-log');
    var form = document.getElementById('assistant-form');
    var input = document.getElementById('assistant-input');
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var conversationId = null;
    var loaded = false;

    function add(text, mine, muted) {
        var div = document.createElement('div');
        div.className = 'bc-msg ' + (mine ? 'mine' : 'theirs') + (muted ? ' text-muted small' : '');
        div.textContent = text;
        log.appendChild(div);
        log.scrollTop = log.scrollHeight;
        return div;
    }

    function headers() {
        return { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' };
    }

    function loadHistory() {
        if (loaded) { return; }
        loaded = true;
        fetch(root.getAttribute('data-latest-url'), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data || !data.conversation_id) { add(root.getAttribute('data-greeting'), false, false); return null; }
                conversationId = data.conversation_id;
                return fetch(root.getAttribute('data-history-url').replace('__ID__', String(conversationId)), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (h) { if (h && h.messages) { h.messages.forEach(function (m) { add(m.content, m.role === 'user', false); }); } });
            })
            .catch(function () { add(root.getAttribute('data-greeting'), false, false); });
    }

    button.addEventListener('click', function () {
        var open = panel.classList.toggle('open');
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { loadHistory(); input.focus(); }
    });

    document.getElementById('assistant-close').addEventListener('click', function () {
        panel.classList.remove('open');
        button.setAttribute('aria-expanded', 'false');
    });

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        var text = input.value.trim();
        if (!text) { return; }
        add(text, true, false);
        input.value = '';
        var waiting = add('Thinking...', false, true);
        var send = form.querySelector('button[type="submit"]');
        send.disabled = true;

        fetch(root.getAttribute('data-ask-url'), {
            method: 'POST', headers: headers(), credentials: 'same-origin',
            body: JSON.stringify({ message: text, conversation_id: conversationId })
        }).then(function (r) {
            return r.json().then(function (data) { return { status: r.status, data: data }; });
        }).then(function (res) {
            waiting.remove();
            if (res.status === 429) { add('You are asking too quickly. Please wait a moment.', false, true); return; }
            if (res.status >= 400) { add((res.data && res.data.message) || 'The assistant could not answer right now.', false, true); return; }
            conversationId = res.data.conversation_id || conversationId;
            if (res.data.notice) { add(res.data.notice, false, true); }
            add(res.data.reply, false, false);
        }).catch(function () {
            waiting.remove();
            add('Network problem. Please try again.', false, true);
        }).finally(function () { send.disabled = false; input.focus(); });
    }, true);
})();

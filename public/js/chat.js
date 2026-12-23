/* One-thread-per-customer messaging with simple polling. Message text is inserted with
   textContent only, never as HTML. */
(function () {
    'use strict';

    var box = document.getElementById('chat');
    if (!box) { return; }

    var form = document.getElementById('chat-form');
    var pollUrl = box.getAttribute('data-poll-url');
    var lastId = parseInt(box.getAttribute('data-last-id'), 10) || 0;
    var csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var interval = parseInt(box.getAttribute('data-interval'), 10) || 8000;

    function render(message) {
        if (box.querySelector('[data-id="' + message.id + '"]')) { return; }
        var div = document.createElement('div');
        div.className = 'bc-msg ' + (message.mine ? 'mine' : 'theirs');
        div.setAttribute('data-id', String(message.id));
        div.appendChild(document.createTextNode(message.body));
        var at = document.createElement('span');
        at.className = 'at';
        at.textContent = message.at;
        div.appendChild(at);
        box.appendChild(div);
        lastId = Math.max(lastId, message.id);
        box.scrollTop = box.scrollHeight;
        var empty = document.getElementById('chat-empty');
        if (empty) { empty.remove(); }
    }

    function poll() {
        if (document.visibilityState === 'hidden') { return; }
        fetch(pollUrl + '?after=' + lastId, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) { if (data && data.messages) { data.messages.forEach(render); } })
            .catch(function () { /* ignore: next poll retries */ });
    }

    box.scrollTop = box.scrollHeight;
    window.setInterval(poll, interval);

    if (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            event.stopImmediatePropagation();
            var textarea = form.querySelector('textarea');
            var body = textarea.value.trim();
            if (!body) { return; }
            var button = form.querySelector('button[type="submit"]');
            button.disabled = true;
            fetch(form.getAttribute('action'), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body: JSON.stringify({ body: body })
            }).then(function (r) {
                return r.json().then(function (data) { return { ok: r.ok, data: data }; });
            }).then(function (res) {
                if (res.ok && res.data.message) {
                    render(res.data.message);
                    textarea.value = '';
                } else {
                    var err = document.getElementById('chat-error');
                    if (err) { err.textContent = (res.data && res.data.message) || 'Could not send the message.'; err.classList.remove('d-none'); }
                }
            }).catch(function () {
                var err = document.getElementById('chat-error');
                if (err) { err.textContent = 'Network problem. Please try again.'; err.classList.remove('d-none'); }
            }).finally(function () { button.disabled = false; });
        }, true);
    }
})();

/* Bulk order form: add/remove product lines, per-line sizes, running totals and the MOQ check.
   The MOQ check here is a convenience. The server enforces the same rule and is the authority. */
(function () {
    'use strict';

    var form = document.getElementById('order-form');
    if (!form) { return; }

    var moq = parseInt(form.getAttribute('data-moq'), 10) || 100;
    var moqMessage = form.getAttribute('data-moq-message') || ('Minimum order quantity is ' + moq + ' pieces. Please order at least ' + moq + ' pieces to continue.');
    var lines = document.getElementById('order-lines');
    var template = document.getElementById('line-template');
    var addButton = document.getElementById('add-line');
    var nextIndex = parseInt(lines.getAttribute('data-next-index'), 10) || lines.children.length;
    var modalEl = document.getElementById('moq-modal');

    function money(value) {
        return 'BDT ' + value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function parseJson(text) {
        try { return JSON.parse(text || '[]'); } catch (e) { return []; }
    }

    function productOption(select) {
        return select.options[select.selectedIndex];
    }

    function renderOptions(line) {
        var select = line.querySelector('[data-field="product"]');
        var option = productOption(select);
        var colors = option && option.value ? parseJson(option.getAttribute('data-colors')) : [];
        var sizes = option && option.value ? parseJson(option.getAttribute('data-sizes')) : [];
        var index = line.getAttribute('data-index');

        var colorSelect = line.querySelector('[data-field="color"]');
        var chosen = colorSelect.getAttribute('data-selected') || colorSelect.value;
        colorSelect.innerHTML = '';
        var none = document.createElement('option');
        none.value = '';
        none.textContent = colors.length ? 'Choose colour' : 'Not applicable';
        colorSelect.appendChild(none);
        colors.forEach(function (c) {
            var o = document.createElement('option');
            o.value = c; o.textContent = c; if (c === chosen) { o.selected = true; }
            colorSelect.appendChild(o);
        });
        colorSelect.disabled = colors.length === 0;
        colorSelect.removeAttribute('data-selected');

        var box = line.querySelector('[data-field="sizes"]');
        var existing = {};
        box.querySelectorAll('input').forEach(function (input) { existing[input.getAttribute('data-size')] = input.value; });
        box.innerHTML = '';
        sizes.forEach(function (size) {
            var wrap = document.createElement('div');
            wrap.className = 'col-4 col-md-2';
            var label = document.createElement('label');
            label.className = 'form-label small mb-0';
            label.textContent = size;
            var input = document.createElement('input');
            input.type = 'number'; input.min = '0'; input.step = '1'; input.className = 'form-control form-control-sm';
            input.name = 'items[' + index + '][sizes][' + size + ']';
            input.setAttribute('data-size', size);
            if (existing[size]) { input.value = existing[size]; }
            wrap.appendChild(label); wrap.appendChild(input); box.appendChild(wrap);
        });
        line.querySelector('[data-sizes-wrap]').classList.toggle('d-none', sizes.length === 0);

        var hint = line.querySelector('[data-field="hint"]');
        if (option && option.value) {
            var made = option.getAttribute('data-made') === '1';
            hint.textContent = made ? 'Made to order.' : 'Available: ' + option.getAttribute('data-stock') + ' pcs.';
        } else {
            hint.textContent = '';
        }
    }

    function recalc() {
        var qty = 0; var amount = 0;
        lines.querySelectorAll('.bc-line').forEach(function (line) {
            var option = productOption(line.querySelector('[data-field="product"]'));
            var q = parseInt(line.querySelector('[data-field="quantity"]').value, 10) || 0;
            var price = option && option.value ? parseFloat(option.getAttribute('data-price')) : 0;
            var lineTotal = q * price;
            line.querySelector('[data-field="line-total"]').textContent = money(lineTotal);
            qty += q; amount += lineTotal;
        });
        document.getElementById('total-qty').textContent = qty.toLocaleString('en-US');
        document.getElementById('total-amount').textContent = money(amount);
    }

    function bindLine(line) {
        line.querySelector('[data-field="product"]').addEventListener('change', function () { renderOptions(line); recalc(); });
        line.querySelector('[data-field="quantity"]').addEventListener('input', recalc);
        line.querySelector('[data-remove-line]').addEventListener('click', function () {
            if (lines.querySelectorAll('.bc-line').length > 1) { line.remove(); recalc(); }
        });
        renderOptions(line);
    }

    function addLine() {
        var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));
        var holder = document.createElement('div');
        holder.innerHTML = html.trim();
        var line = holder.firstElementChild;
        lines.appendChild(line);
        nextIndex += 1;
        bindLine(line);
        recalc();
    }

    lines.querySelectorAll('.bc-line').forEach(bindLine);
    if (lines.children.length === 0) { addLine(); }
    if (addButton) { addButton.addEventListener('click', addLine); }
    recalc();

    function showMoqAlert() {
        var text = document.getElementById('moq-modal-text');
        if (text) { text.textContent = moqMessage; }
        if (modalEl && window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
        } else {
            window.alert(moqMessage);
        }
    }

    form.addEventListener('submit', function (event) {
        var bad = false;
        lines.querySelectorAll('[data-field="quantity"]').forEach(function (input) {
            var q = parseInt(input.value, 10);
            if (isNaN(q) || q < moq) { bad = true; input.classList.add('is-invalid'); } else { input.classList.remove('is-invalid'); }
        });
        if (bad) {
            event.preventDefault();
            event.stopImmediatePropagation();
            showMoqAlert();
        }
    }, true);
})();

/* BuyingCore: small, dependency-free helpers. All behaviour is attached through data-* attributes
   so no inline scripts are needed (the Content-Security-Policy forbids them). */
(function () {
    'use strict';

    // 1. Confirm before destructive actions: <form data-confirm="Cancel this order?">
    document.addEventListener('submit', function (event) {
        var form = event.target;
        var message = form.getAttribute && form.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });

    // 2. Prevent double submits on POST forms.
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (event.defaultPrevented || form.getAttribute('data-allow-resubmit') !== null) { return; }
        var method = (form.getAttribute('method') || 'get').toLowerCase();
        if (method !== 'post') { return; }
        window.setTimeout(function () {
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach(function (button) {
                button.disabled = true;
            });
        }, 0);
    });

    // Re-enable submit buttons when restored from browser back/forward cache.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            document.querySelectorAll('button[type="submit"]:disabled').forEach(function (b) { b.disabled = false; });
        }
    });

    // 3. Password show/hide toggle: <button data-password-toggle="input-id">
    document.addEventListener('click', function (event) {
        var btn = event.target.closest && event.target.closest('[data-password-toggle]');
        if (!btn) { return; }

        var inputId = btn.getAttribute('data-password-toggle');
        var input = document.getElementById(inputId);
        if (!input) { return; }

        var revealing = input.type === 'password';
        input.type = revealing ? 'text' : 'password';
        btn.setAttribute('aria-pressed', revealing ? 'true' : 'false');
        btn.setAttribute('aria-label', revealing ? 'Hide password' : 'Show password');

        var eyeShow = btn.querySelector('[data-eye-show]');
        var eyeHide = btn.querySelector('[data-eye-hide]');
        if (eyeShow) { eyeShow.classList.toggle('d-none', revealing); }
        if (eyeHide) { eyeHide.classList.toggle('d-none', !revealing); }
    });

    // 4. 2FA QR Setup Stepper (CSP-safe replacement for inline script):
    //    <button data-twofa-step="2"> / <button data-twofa-step="1">
    document.addEventListener('click', function (event) {
        var btn = event.target.closest && event.target.closest('[data-twofa-step]');
        if (!btn) { return; }

        var targetStep = btn.getAttribute('data-twofa-step');
        var step1 = document.getElementById('twofa-step-1');
        var step2 = document.getElementById('twofa-step-2');
        var indicator = document.getElementById('twofa-step-indicator');
        var codeInput = document.getElementById('confirm-code');

        if (!step1 || !step2) { return; }

        var goStep2 = targetStep === '2';
        step1.classList.toggle('d-none', goStep2);
        step2.classList.toggle('d-none', !goStep2);

        if (indicator) {
            indicator.textContent = goStep2 ? 'Step 2 of 2' : 'Step 1 of 2';
        }
        if (goStep2 && codeInput) {
            codeInput.focus();
        }
    });

    // 5. CSP-safe print trigger: <button data-print-page>
    document.addEventListener('click', function (event) {
        var btn = event.target.closest && event.target.closest('[data-print-page]');
        if (btn) {
            event.preventDefault();
            window.print();
        }
    });

    // 6. Catalog smooth AJAX navigation (no full page reload on sidebar category/filter/pagination clicks)
    var catalogResults = document.getElementById('catalog-results');
    if (catalogResults) {
        var catalogAbort = null;
        var catalogForm = document.getElementById('catalog-filter-form');

        var syncActiveCategory = function (urlString) {
            var parsed;
            try { parsed = new URL(urlString, window.location.origin); } catch (e) { return; }
            var activeSlug = parsed.searchParams.get('category') || '';

            document.querySelectorAll('[data-catalog-category]').forEach(function (link) {
                var slug = link.getAttribute('data-catalog-category') || '';
                var isActive = slug === activeSlug;
                link.classList.toggle('active', isActive);
                link.setAttribute('aria-current', isActive ? 'page' : 'false');
            });

            if (catalogForm) {
                var catSelect = catalogForm.querySelector('select[name="category"]');
                if (catSelect) { catSelect.value = activeSlug; }
                var qInput = catalogForm.querySelector('input[name="q"]');
                if (qInput) { qInput.value = parsed.searchParams.get('q') || ''; }
                var badgeSelect = catalogForm.querySelector('select[name="badge"]');
                if (badgeSelect) { badgeSelect.value = parsed.searchParams.get('badge') || ''; }
                var sortSelect = catalogForm.querySelector('select[name="sort"]');
                if (sortSelect) { sortSelect.value = parsed.searchParams.get('sort') || 'newest'; }
            }
        };

        var loadCatalogUrl = function (urlString, pushHistory) {
            if (catalogAbort) { catalogAbort.abort(); }
            catalogAbort = new AbortController();

            catalogResults.style.transition = 'opacity 150ms ease';
            catalogResults.style.opacity = '0.45';
            catalogResults.setAttribute('aria-busy', 'true');

            window.fetch(urlString, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Catalog-Partial': '1',
                    'Accept': 'text/html'
                },
                signal: catalogAbort.signal
            })
            .then(function (response) {
                if (!response.ok) { throw new Error('HTTP ' + response.status); }
                return response.text();
            })
            .then(function (html) {
                catalogResults.innerHTML = html;
                catalogResults.style.opacity = '1';
                catalogResults.setAttribute('aria-busy', 'false');
                if (pushHistory) {
                    window.history.pushState({ catalogUrl: urlString }, '', urlString);
                }
                syncActiveCategory(urlString);
            })
            .catch(function (err) {
                if (err && err.name === 'AbortError') { return; }
                // Fallback to normal navigation if AJAX fails.
                window.location.href = urlString;
            });
        };

        // Intercept sidebar category links, clear links, and pagination inside catalog results.
        document.addEventListener('click', function (event) {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                return;
            }
            var link = event.target.closest && event.target.closest('a[data-catalog-ajax], #catalog-results .pagination a');
            if (!link || !link.href) { return; }

            var parsed = new URL(link.href, window.location.origin);
            if (parsed.origin !== window.location.origin) { return; }

            event.preventDefault();
            loadCatalogUrl(parsed.toString(), true);
        });

        // Intercept catalog filter form submit.
        if (catalogForm) {
            catalogForm.addEventListener('submit', function (event) {
                event.preventDefault();
                var params = new URLSearchParams(new FormData(catalogForm));
                // Strip empty params for cleaner URLs.
                Array.from(params.keys()).forEach(function (key) {
                    if (!params.get(key)) { params.delete(key); }
                });
                var action = catalogForm.getAttribute('action') || window.location.pathname;
                var query = params.toString();
                loadCatalogUrl(query ? (action + '?' + query) : action, true);
            });
        }

        // Handle browser back/forward buttons seamlessly.
        window.addEventListener('popstate', function () {
            loadCatalogUrl(window.location.href, false);
        });
    }

    // 7. Job presets on the staff form.
    document.addEventListener('click', function (event) {
        var button = event.target.closest && event.target.closest('[data-permission-preset]');
        if (!button) { return; }
        var wanted;
        try { wanted = JSON.parse(button.getAttribute('data-permission-preset')); } catch (e) { return; }
        var form = button.closest('form');
        if (!form || !Array.isArray(wanted)) { return; }
        form.querySelectorAll('input[type="checkbox"][name="permissions[]"]').forEach(function (box) {
            box.checked = wanted.indexOf(box.value) !== -1;
        });
    });

    // 8. Select-all checkboxes.
    document.addEventListener('change', function (event) {
        var target = event.target;
        var group = target.getAttribute && target.getAttribute('data-select-all');
        if (group) {
            document.querySelectorAll('[data-select-item="' + group + '"]').forEach(function (box) { box.checked = target.checked; });
        }
        if (target.getAttribute && target.getAttribute('data-select-item')) {
            updateBulkBar(target.getAttribute('data-select-item'));
        } else if (group) {
            updateBulkBar(group);
        }
    });

    function updateBulkBar(group) {
        var count = document.querySelectorAll('[data-select-item="' + group + '"]:checked').length;
        document.querySelectorAll('[data-bulk-bar="' + group + '"]').forEach(function (bar) {
            bar.classList.toggle('d-none', count === 0);
            var label = bar.querySelector('[data-bulk-count]');
            if (label) { label.textContent = String(count); }
        });
    }

    // 9. Auto-dismiss alerts.
    document.querySelectorAll('.alert[data-autodismiss]').forEach(function (alert) {
        window.setTimeout(function () { alert.classList.add('d-none'); }, 8000);
    });

    // 10. Mobile admin sidebar toggle.
    var toggle = document.getElementById('side-toggle');
    if (toggle) {
        toggle.addEventListener('click', function () {
            var side = document.querySelector('.bc-side');
            if (side) { toggle.setAttribute('aria-expanded', side.classList.toggle('open') ? 'true' : 'false'); }
        });
    }

    // 11. Charts.
    if (window.Chart) {
        document.querySelectorAll('canvas[data-chart]').forEach(function (canvas) {
            try {
                new window.Chart(canvas, JSON.parse(canvas.getAttribute('data-chart')));
            } catch (e) {
                canvas.replaceWith(document.createTextNode('Chart unavailable.'));
            }
        });
    }
})();

/* BC_SIDEBAR_SCROLL_FIX */
(function () {
  function initSidebarScroll() {
    var link = document.querySelector('a[href*="/admin/settings"], a[href*="/admin/orders"]');
    var sidebar = document.querySelector('aside.bc-sidebar, aside.sidebar, .bc-sidebar, .admin-sidebar, aside')
      || (link ? link.closest('aside, nav') : null);
    if (!sidebar) return;

    if (window.innerWidth >= 992) {
      var pos = window.getComputedStyle(sidebar).position;
      sidebar.classList.add(pos === 'fixed' ? 'bc-sb-fixed' : 'bc-sb-sticky');
    }

    var key = 'bc_admin_sidebar_scroll';
    var saved = sessionStorage.getItem(key);
    if (saved !== null) {
      var top = parseInt(saved, 10);
      if (!isNaN(top)) sidebar.scrollTop = top;
    }

    var active = sidebar.querySelector('a.active, a[aria-current="page"], .active > a');
    if (active) {
      var sr = sidebar.getBoundingClientRect();
      var ar = active.getBoundingClientRect();
      if (ar.top < sr.top + 16 || ar.bottom > sr.bottom - 16) {
        sidebar.scrollTop += (ar.top - sr.top) - (sidebar.clientHeight / 2) + (ar.height / 2);
      }
    }

    var save = function () {
      sessionStorage.setItem(key, String(sidebar.scrollTop));
    };
    sidebar.addEventListener('scroll', save, { passive: true });
    sidebar.addEventListener('click', function (e) {
      if (e.target && e.target.closest('a')) save();
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSidebarScroll);
  } else {
    initSidebarScroll();
  }
})();

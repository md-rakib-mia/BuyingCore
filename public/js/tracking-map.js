/* Google Maps for authorized tracking views. If the key is missing, restricted, invalid, or the
   script cannot load, the map block is hidden and the status-only view stays. No error is thrown. */
(function () {
    'use strict';

    var el = document.getElementById('tracking-map');
    if (!el) { return; }

    var key = el.getAttribute('data-key');
    var points = [];
    try { points = JSON.parse(el.getAttribute('data-points') || '[]'); } catch (e) { points = []; }

    function fallback() {
        el.classList.add('d-none');
        var note = document.getElementById('map-fallback');
        if (note) { note.classList.remove('d-none'); }
    }

    if (!key || points.length === 0) { fallback(); return; }

    // Google calls this when the key is rejected (invalid, referrer-restricted, billing disabled).
    window.gm_authFailure = fallback;

    window.__bcMapReady = function () {
        try {
            var map = new window.google.maps.Map(el, { center: points[0], zoom: 12, mapTypeControl: false, streetViewControl: false });
            points.forEach(function (p) {
                new window.google.maps.Marker({ position: { lat: p.lat, lng: p.lng }, map: map, title: p.label || '' });
            });
        } catch (e) { fallback(); }
    };

    var script = document.createElement('script');
    script.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key) + '&callback=__bcMapReady';
    script.async = true;
    script.onerror = fallback;
    document.head.appendChild(script);
})();

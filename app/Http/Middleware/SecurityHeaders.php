<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds browser security headers to every web response.
 *
 * Content-Security-Policy uses a per-request nonce: inline <script> tags in Blade must carry
 * nonce="{{ $cspNonce }}". Inline style attributes are allowed (progress bars use them).
 * Allowed third-party hosts: cdn.jsdelivr.net (Bootstrap, Chart.js) and, only when a key is
 * configured, Google Maps.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));

        View::share('cspNonce', $nonce);
        $request->attributes->set('csp_nonce', $nonce);

        /** @var Response $response */
        $response = $next($request);

        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        $hsts = (int) config('buyingcore.security.hsts_max_age', 0);
        if ($hsts > 0 && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age='.$hsts);
        }

        $mode = (string) config('buyingcore.security.csp', 'enforce');
        if ($mode !== 'off') {
            $name = $mode === 'report' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $headers->set($name, $this->policy($nonce));
        }

        // Pages behind login must not be served from the browser cache after logout.
        if ($request->user() !== null) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $maps = filled(config('buyingcore.maps.api_key'));

        $scriptSrc = ["'self'", "'nonce-{$nonce}'", 'https://cdn.jsdelivr.net'];
        $styleSrc = ["'self'", "'unsafe-inline'", 'https://cdn.jsdelivr.net'];
        $fontSrc = ["'self'", 'data:', 'https://cdn.jsdelivr.net'];
        $imgSrc = ["'self'", 'data:', 'blob:'];
        $connectSrc = ["'self'"];

        if ($maps) {
            array_push($scriptSrc, 'https://maps.googleapis.com');
            array_push($styleSrc, 'https://fonts.googleapis.com');
            array_push($fontSrc, 'https://fonts.gstatic.com');
            array_push($imgSrc, 'https://maps.gstatic.com', 'https://maps.googleapis.com', 'https://*.googleapis.com', 'https://*.ggpht.com');
            array_push($connectSrc, 'https://maps.googleapis.com');
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $scriptSrc),
            'style-src '.implode(' ', $styleSrc),
            'font-src '.implode(' ', $fontSrc),
            'img-src '.implode(' ', $imgSrc),
            'connect-src '.implode(' ', $connectSrc),
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ]);
    }
}

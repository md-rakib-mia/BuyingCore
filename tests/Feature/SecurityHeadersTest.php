<?php

namespace Tests\Feature;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    /** Returns the value of one CSP directive, for example "script-src". */
    private function directive(string $csp, string $name): string
    {
        foreach (explode(';', $csp) as $part) {
            $part = trim($part);
            if (str_starts_with($part, $name.' ') || $part === $name) {
                return $part;
            }
        }

        return '';
    }

    public function test_every_response_carries_the_basic_security_headers(): void
    {
        $response = $this->get(route('home'));

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
        $this->assertNotEmpty($response->headers->get('Permissions-Policy'));
    }

    public function test_the_csp_uses_a_nonce_and_never_allows_inline_scripts(): void
    {
        $csp = (string) $this->get(route('login'))->headers->get('Content-Security-Policy');

        $script = $this->directive($csp, 'script-src');

        $this->assertMatchesRegularExpression("/'nonce-[A-Za-z0-9+\\/=]+'/", $script);
        $this->assertStringNotContainsString("'unsafe-inline'", $script);
        $this->assertStringNotContainsString("'unsafe-eval'", $script);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
    }

    public function test_the_nonce_is_fresh_on_every_request_and_matches_the_page(): void
    {
        $first = $this->get(route('login'));
        $second = $this->get(route('login'));

        preg_match("/'nonce-([^']+)'/", (string) $first->headers->get('Content-Security-Policy'), $a);
        preg_match("/'nonce-([^']+)'/", (string) $second->headers->get('Content-Security-Policy'), $b);

        $this->assertNotEmpty($a[1] ?? null);
        $this->assertNotSame($a[1], $b[1]);
        $this->assertStringContainsString('nonce="'.$a[1].'"', $first->getContent());
    }

    public function test_pages_contain_no_inline_scripts_or_event_handlers(): void
    {
        $customer = $this->customer();
        $order = $this->placeOrder($customer);

        $pages = [
            [null, route('home')],
            [null, route('login')],
            [null, route('register')],
            [null, route('catalog.index')],
            [null, route('tracking.show')],
            [$customer, route('customer.dashboard')],
            [$customer, route('customer.orders.create')],
            [$customer, route('customer.orders.show', ['orderNumber' => $order->order_number])],
            [$customer, route('customer.messages.index')],
            [$this->owner(), route('admin.dashboard')],
            [$this->owner(), route('admin.orders.index')],
            [$this->owner(), route('admin.orders.show', $order)],
        ];

        foreach ($pages as [$user, $url]) {
            $user ? $this->actingAs($user) : $this->app['auth']->forgetGuards();
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertDoesNotMatchRegularExpression('/\son(click|change|submit|load|error|input|mouseover)\s*=/i', $html, "inline handler on {$url}");
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)[^>]*>/i', $html, "inline <script> on {$url}");
            $this->assertDoesNotMatchRegularExpression('/javascript:/i', $html, "javascript: URL on {$url}");
        }
    }

    public function test_signed_in_pages_are_not_cacheable_but_public_pages_are_left_alone(): void
    {
        $guest = $this->get(route('home'));
        $this->assertStringNotContainsString('no-store', (string) $guest->headers->get('Cache-Control'));

        $signedIn = $this->actingAs($this->customer())->get(route('customer.dashboard'));
        $this->assertStringContainsString('no-store', (string) $signedIn->headers->get('Cache-Control'));
    }

    public function test_hsts_is_only_sent_over_https(): void
    {
        config(['buyingcore.security.hsts_max_age' => 31536000]);

        $this->get('http://localhost/')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_hsts_can_be_switched_off(): void
    {
        config(['buyingcore.security.hsts_max_age' => 0]);

        $this->get('https://localhost/')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_google_maps_hosts_are_allowed_only_when_a_key_is_configured(): void
    {
        config(['buyingcore.maps.api_key' => null]);
        $without = (string) $this->get(route('home'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('maps.googleapis.com', $without);

        config(['buyingcore.maps.api_key' => 'test-key-not-real']);
        $with = (string) $this->get(route('home'))->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('https://maps.googleapis.com', $this->directive($with, 'script-src'));
    }

    public function test_csp_mode_report_uses_the_report_only_header_and_off_sends_none(): void
    {
        config(['buyingcore.security.csp' => 'report']);
        $report = $this->get(route('home'));
        $report->assertHeaderMissing('Content-Security-Policy');
        $this->assertNotEmpty($report->headers->get('Content-Security-Policy-Report-Only'));

        config(['buyingcore.security.csp' => 'off']);
        $off = $this->get(route('home'));
        $off->assertHeaderMissing('Content-Security-Policy');
        $off->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    public function test_the_only_third_party_script_host_is_the_cdn(): void
    {
        config(['buyingcore.maps.api_key' => null]);
        $csp = (string) $this->get(route('home'))->headers->get('Content-Security-Policy');

        $script = $this->directive($csp, 'script-src');
        preg_match_all('#https://[^\s;]+#', $script, $hosts);

        $this->assertSame(['https://cdn.jsdelivr.net'], $hosts[0]);
    }
}

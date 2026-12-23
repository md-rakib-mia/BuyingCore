<?php

declare(strict_types=1);

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\GatewayPayment;
use App\Services\OnlinePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Payment gateway callback endpoints (SSLCommerz, aamarPay).
 *
 * Routes are intentionally stateless (no session/CSRF). No input field is trusted directly;
 * every payment confirmation is verified server-to-server by OnlinePaymentService, and each
 * route enforces strict provider isolation.
 */
class GatewayCallbackController extends Controller
{
    public function success(Request $request, OnlinePaymentService $service): RedirectResponse
    {
        $gp = $service->handleCallback('success', $this->payload($request), $this->providerFromRoute($request));

        return $this->back($gp);
    }

    public function fail(Request $request, OnlinePaymentService $service): RedirectResponse
    {
        if ($request->isMethod('get')) {
            return $this->back(null);
        }

        $gp = $service->handleCallback('fail', $this->payload($request), $this->providerFromRoute($request));

        return $this->back($gp);
    }

    public function cancel(Request $request, OnlinePaymentService $service): RedirectResponse
    {
        if ($request->isMethod('get')) {
            return $this->back(null);
        }

        $gp = $service->handleCallback('cancel', $this->payload($request), $this->providerFromRoute($request));

        return $this->back($gp);
    }

    public function ipn(Request $request, OnlinePaymentService $service): Response
    {
        $service->handleCallback('ipn', $this->payload($request), $this->providerFromRoute($request));

        // Always return 200 OK so unknown transaction IDs cannot be enumerated.
        return response('OK', 200)->header('Content-Type', 'text/plain');
    }

    /** Extract the provider key from route name `payments.{provider}.*`. */
    private function providerFromRoute(Request $request): ?string
    {
        $name = (string) ($request->route()?->getName() ?? '');
        $parts = explode('.', $name);

        return ($parts[0] ?? null) === 'payments' && ! empty($parts[1]) ? $parts[1] : null;
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        return $request->isJson() ? (array) $request->json()->all() : $request->post();
    }

    private function back(?GatewayPayment $gp): RedirectResponse
    {
        return redirect()->to(
            route('customer.invoices.index', $gp ? ['tx' => $gp->tran_id] : []),
            303
        );
    }
}
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When REQUIRE_2FA is on, Staff, Admin and Owner Admin accounts without two-factor sign-in can
 * only reach the security page (to set it up), the password change page and sign-out.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->mustSetUpTwoFactor()) {
            return $next($request);
        }

        if ($request->routeIs('admin.security.*', 'password.force', 'password.force.update', 'logout')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Set up two-factor sign-in before continuing.'], 403);
        }

        return redirect()->route('admin.security.show')
            ->with('warning', 'For security, set up two-factor sign-in with an authenticator app before continuing.');
    }
}

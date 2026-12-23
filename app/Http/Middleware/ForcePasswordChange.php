<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Newly provisioned privileged accounts (and accounts whose password an admin reset) must choose
 * a new password before using anything else. Only the change form and logout stay reachable.
 */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->routeIs('password.force', 'password.force.update', 'logout')) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'You must change your password before continuing.'], 403);
        }

        return redirect()->route('password.force')
            ->with('warning', 'For security, please choose a new password before continuing.');
    }
}

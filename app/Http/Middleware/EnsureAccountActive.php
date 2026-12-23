<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends the session of an account that was deactivated (or never verified) after it logged in,
 * so disabling a staff member takes effect on their very next request.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        $message = null;

        if (! $user->is_active) {
            $message = 'Your account has been deactivated. Please contact the administrator.';
        } elseif ($user->isSupplier() && ($user->supplier === null || ! $user->supplier->is_active || $user->supplier->trashed())) {
            $message = 'Your supplier account is no longer active. Please contact the buying house.';
        } elseif ($user->isCustomer() && $user->email_verified_at === null) {
            $message = 'Please verify your email address to continue.';
        }

        if ($message === null) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return redirect()->route('login')->with('error', $message);
    }
}

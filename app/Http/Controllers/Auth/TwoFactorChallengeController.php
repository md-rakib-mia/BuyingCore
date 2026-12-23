<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\LoginCompleter;
use App\Services\TwoFactorService;
use App\Support\PendingTwoFactor;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The second step of sign-in for accounts with two-factor on. */
class TwoFactorChallengeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (PendingTwoFactor::user($request) === null) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request, TwoFactorService $twoFactor, LoginCompleter $completer, RateLimiter $limiter, AuditLogger $audit): RedirectResponse
    {
        $user = PendingTwoFactor::user($request);

        if ($user === null || ! $user->is_active) {
            PendingTwoFactor::clear($request);

            return redirect()->route('login')->with('warning', 'Your sign-in expired. Please sign in again.');
        }

        $request->validate(['code' => ['required', 'string', 'max:32']]);

        // Per account, from any address: a stolen password does not allow unlimited guessing.
        $key = '2fa-fail:'.$user->getKey();
        $max = (int) config('buyingcore.two_factor.max_failures');

        if ($limiter->tooManyAttempts($key, $max)) {
            PendingTwoFactor::clear($request);
            $minutes = (int) ceil($limiter->availableIn($key) / 60);

            return redirect()->route('login')->withErrors(['login' => "Too many wrong codes. Try again in about {$minutes} minute(s)."]);
        }

        if (! $twoFactor->verifyLogin($user, (string) $request->input('code'))) {
            $limiter->hit($key, (int) config('buyingcore.two_factor.lockout_seconds'));
            $audit->log('auth.2fa_failed', $user, [], $user);

            throw ValidationException::withMessages(['code' => 'That code is not correct. Enter the 6-digit code from your app, or a recovery code.']);
        }

        $limiter->clear($key);
        $remember = PendingTwoFactor::remember($request);
        PendingTwoFactor::clear($request);

        return $completer->complete($request, $user, $remember);
    }

    public function cancel(Request $request): RedirectResponse
    {
        PendingTwoFactor::clear($request);

        return redirect()->route('login');
    }
}

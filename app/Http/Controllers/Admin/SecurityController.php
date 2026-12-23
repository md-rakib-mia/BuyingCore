<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Signed-in staff member's two-factor authentication management.
 */
class SecurityController extends Controller
{
    public function show(Request $request, TwoFactorService $twoFactor): View
    {
        $user = $request->user();
        $enabled = $user->hasTwoFactor();
        $pendingSecret = ! $enabled && filled($user->two_factor_secret)
            ? (string) $user->two_factor_secret
            : null;

        return view('admin.security.show', [
            'user' => $user,
            'enabled' => $enabled,
            'pendingSecret' => $pendingSecret,
            'setupUri' => $pendingSecret !== null
                ? Totp::uri($pendingSecret, $user->email, (string) config('buyingcore.two_factor.issuer', config('app.name')))
                : null,
            'remaining' => $twoFactor->remainingRecoveryCodes($user),
            'recoveryCodes' => session('recovery_codes'),
            'required' => Setting::twoFactorRequired(),
        ]);
    }

    public function start(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $this->throttle($request, '2fa-start', maxAttempts: 5, decaySeconds: 60, errorField: 'password');

        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ]);

        // A stolen session alone must not be able to enrol an attacker's authenticator app.
        if (! Hash::check($data['password'], (string) $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'The password is not correct.']);
        }

        $twoFactor->beginSetup($request->user());

        return redirect()->route('admin.security.show')
            ->with('success', 'QR code generated. Scan it with your authenticator app and enter the 6-digit code below to finish.');
    }

    public function cancel(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $twoFactor->cancelSetup($request->user());

        return redirect()->route('admin.security.show')
            ->with('success', 'Pending two-factor setup cancelled.');
    }

    public function confirm(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $this->throttle($request, '2fa-confirm', maxAttempts: 5, decaySeconds: 60, errorField: 'code');

        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $codes = $twoFactor->confirm($request->user(), $data['code']);
        $this->rotate($request);

        return redirect()->route('admin.security.show')
            ->with('recovery_codes', $codes)
            ->with('success', 'Two-factor sign-in is on. Save your recovery codes now: they are shown only once.');
    }

    public function disable(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $this->throttle($request, '2fa-disable', maxAttempts: 5, decaySeconds: 60, errorField: 'code');

        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32'],
        ]);

        $twoFactor->disable($request->user(), $data['password'], $data['code']);
        $this->rotate($request);

        return redirect()->route('admin.security.show')
            ->with('success', 'Two-factor sign-in is off.');
    }

    public function recoveryCodes(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $this->throttle($request, '2fa-recovery', maxAttempts: 5, decaySeconds: 60, errorField: 'password');

        $data = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ]);

        return redirect()->route('admin.security.show')
            ->with('recovery_codes', $twoFactor->regenerateRecoveryCodes($request->user(), $data['password']))
            ->with('success', 'New recovery codes created. The old ones no longer work.');
    }

    /**
     * Per-user + IP rate limiting to prevent password/TOTP brute-force on sensitive 2FA endpoints.
     */
    private function throttle(
        Request $request,
        string $action,
        int $maxAttempts,
        int $decaySeconds,
        string $errorField
    ): void {
        $key = sprintf('%s:%s:%s', $action, $request->user()->getKey(), $request->ip());

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                $errorField => "Too many attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        RateLimiter::hit($key, $decaySeconds);
    }

    /**
     * Rotate session ID and remember-me token after security state changes.
     */
    private function rotate(Request $request): void
    {
        $request->user()->forceFill(['remember_token' => Str::random(60)])->save();
        $request->session()->regenerate();
    }
}
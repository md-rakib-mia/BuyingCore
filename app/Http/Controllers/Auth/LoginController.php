<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Exceptions\OtpThrottledException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LoginCompleter;
use App\Services\Notifier;
use App\Services\OtpService;
use App\Support\LoginThrottle;
use App\Support\PendingOtp;
use App\Support\PendingTwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /** Valid bcrypt hash used for constant-time comparison when the user does not exist. */
    private const DUMMY_HASH = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    public function create(Request $request): View
    {
        $intendedUrl = (string) $request->session()->get('url.intended', '');
        $isSupplierPortal = $request->query('portal') === 'supplier'
            || str_starts_with((string) parse_url($intendedUrl, PHP_URL_PATH), '/supplier');

        return view('auth.login', [
            'portal' => $isSupplierPortal ? 'supplier' : 'default',
        ]);
    }

    public function store(
        LoginRequest $request,
        LoginThrottle $throttle,
        OtpService $otp,
        Notifier $notifier,
        AuditLogger $audit,
        LoginCompleter $completer
    ): RedirectResponse {
        $login = trim((string) $request->input('login'));
        if (str_contains($login, '@')) {
            $login = mb_strtolower($login);
        }

        if ($throttle->tooManyAttempts($request, $login)) {
            $minutes = (int) ceil($throttle->secondsRemaining($request, $login) / 60);

            throw ValidationException::withMessages([
                'login' => "Too many failed sign-in attempts. Please try again in about {$minutes} minute(s), or reset your password.",
            ]);
        }

        $user = User::query()->with('supplier:id,is_active')->byLogin($login)->first();
        $passwordOk = Hash::check((string) $request->input('password'), $user?->password ?? self::DUMMY_HASH);

        if ($user === null || ! $passwordOk) {
            $throttle->hit($request, $login);
            $audit->log('auth.login_failed', null, ['reason' => 'bad_credentials']);

            throw ValidationException::withMessages(['login' => 'These credentials do not match our records.']);
        }

        if (! $user->is_active) {
            $audit->log('auth.login_blocked', $user, ['reason' => 'inactive'], $user);

            throw ValidationException::withMessages(['login' => 'This account is not active. Please contact the administrator.']);
        }

        // Prevent portal sign-in if the supplier account is unlinked or the supplier company is deactivated.
        if ($user->role === User::ROLE_SUPPLIER && ($user->supplier_id === null || ! $user->supplier?->is_active)) {
            $audit->log('auth.login_blocked', $user, ['reason' => 'supplier_inactive'], $user);

            throw ValidationException::withMessages([
                'login' => 'Your supplier company account is currently inactive. Please contact the buying house administrator.',
            ]);
        }

        if ($user->isCustomer() && $user->email_verified_at === null) {
            return $this->continueVerification($request, $user, $otp, $notifier);
        }

        $throttle->clear($request, $login);

        // Two-factor accounts must verify their authenticator code before session completion.
        if (($user->hasTwoFactor() && \App\Models\Setting::get('two_factor_required') !== '0')) {
            PendingTwoFactor::begin($request, $user, $request->boolean('remember'));
            $audit->log('auth.2fa_challenge', $user, [], $user);

            return redirect()->route('two-factor.challenge');
        }

        return $completer->complete($request, $user, $request->boolean('remember'));
    }

    public function destroy(Request $request, AuditLogger $audit): RedirectResponse
    {
        if ($request->user() !== null) {
            $audit->log('auth.logout', $request->user(), [], $request->user());
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function continueVerification(
        Request $request,
        User $user,
        OtpService $otp,
        Notifier $notifier
    ): RedirectResponse {
        try {
            $notifier->sendOtp($user, $otp->issue($user));
            $message = 'Please verify your email first. We sent a new 6-digit code to your address.';
        } catch (OtpThrottledException) {
            $message = 'Please verify your email first. A code was sent a moment ago; enter it below or wait to resend.';
        }

        PendingOtp::begin($request, $user, OtpService::PURPOSE_EMAIL);

        return redirect()->route('verification.notice')->with('warning', $message);
    }
}
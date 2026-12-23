<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\OtpThrottledException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyOtpRequest;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\OtpService;
use App\Support\MailOutcome;
use App\Support\PendingOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Email verification step. Every action works on the account held in the SESSION (PendingOtp);
 * no email address or user id is accepted from the request, so the endpoints cannot be used to
 * probe accounts or to burn another user's attempts.
 */
class OtpController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = PendingOtp::user($request);

        if ($user === null || $user->email_verified_at !== null) {
            PendingOtp::clear($request);

            return redirect()->route('login');
        }

        return view('auth.verify-email', ['maskedEmail' => $this->mask($user->email)]);
    }

    public function verify(VerifyOtpRequest $request, OtpService $otp, AuditLogger $audit): RedirectResponse
    {
        $user = PendingOtp::user($request);

        if ($user === null) {
            return redirect()->route('login')->with('warning', 'Your verification session has expired. Please log in again.');
        }

        $result = $otp->verifyEmail($user, $request->validated('code'));

        if ($result !== OtpService::RESULT_VERIFIED) {
            $audit->log('auth.otp_failed', $user, ['result' => $result], $user);

            throw ValidationException::withMessages(['code' => match ($result) {
                OtpService::RESULT_EXPIRED => 'This code has expired. Use "Resend code" to get a new one.',
                OtpService::RESULT_LOCKED => 'Too many incorrect attempts. Use "Resend code" to get a new one.',
                default => 'That code is not correct.',
            }]);
        }

        PendingOtp::clear($request);

        $audit->log('auth.email_verified', $user, [], $user);

        // Verified: sign the customer in straight away.
        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        return redirect()->route('customer.dashboard')->with('success', 'Your email is verified. Welcome to BuyingCore!');
    }

    public function resend(Request $request, OtpService $otp, Notifier $notifier): RedirectResponse
    {
        $user = PendingOtp::user($request);

        if ($user === null || $user->email_verified_at !== null) {
            return redirect()->route('login');
        }

        try {
            $outcome = $notifier->sendOtp($user, $otp->issue($user));
        } catch (OtpThrottledException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            $outcome === MailOutcome::Failed ? 'error' : 'success',
            $outcome === MailOutcome::Failed
                ? 'We could not send the email right now. Please try again in a minute.'
                : 'A new code was sent. Older codes no longer work.'
        );
    }

    /** a***e@example.com */
    private function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).str_repeat('*', max(1, mb_strlen($local) - 2)).mb_substr($local, -1).'@'.$domain;
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifier;
use App\Services\OtpService;
use App\Support\MailOutcome;
use App\Support\PendingOtp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Creates an UNVERIFIED customer. The role is set here, never read from input, and the account
     * cannot log in until the emailed code is confirmed.
     */
    public function store(RegisterRequest $request, OtpService $otp, Notifier $notifier, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'username' => $data['username'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'terms_accepted_at' => now(),
            ]);

            $user->forceFill([
                'role' => User::ROLE_CUSTOMER,
                'is_active' => true,
                'must_change_password' => false,
            ])->save();

            return $user;
        });

        $audit->log('auth.registered', $user, [], $user);

        $outcome = $notifier->sendOtp($user, $otp->issue($user));

        PendingOtp::begin($request, $user, OtpService::PURPOSE_EMAIL);

        return redirect()->route('verification.notice')->with(
            $outcome === MailOutcome::Failed ? 'warning' : 'success',
            $outcome === MailOutcome::Failed
                ? 'Your account was created, but we could not send the verification email. Use "Resend code" to try again.'
                : 'Account created. We emailed a 6-digit code to your address (check your spam folder too). Enter it below to activate your account.'
        );
    }
}

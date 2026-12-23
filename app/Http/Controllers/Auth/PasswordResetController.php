<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\PasswordRules;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    /** Always answers the same way, so it cannot be used to find out which emails are registered. */
    public function email(ForgotPasswordRequest $request): RedirectResponse
    {
        try {
            Password::sendResetLink(['email' => $request->validated('email')]);
        } catch (Throwable $e) {
            Log::warning('Password reset email failed', ['error' => $e::class]);
        }

        return back()->with('success', 'If an account exists for that email, a password reset link is on its way. The link works for 60 minutes.');
    }

    public function show(Request $request, string $token): View
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(ResetPasswordRequest $request, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validated();

        $status = Password::reset(
            ['email' => $credentials['email'], 'password' => $credentials['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $credentials['token']],
            function (User $user, string $password) use ($audit): void {
                // Accounts that can open the admin panel need the stricter 12-character rule. It is checked only here,
                // after the token has matched, so the form cannot be used to find out which emails are staff accounts.
                // Throwing before the save leaves the token unused, so the person can try again.
                if ($user->isPrivileged() || $user->isSupplier()) {
                    Validator::make(['password' => $password], ['password' => [PasswordRules::privileged()]])->validate();
                }

                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'must_change_password' => false,
                ])->save();

                $audit->log('auth.password_reset', $user, [], $user);

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'This reset link is invalid or has expired. Please request a new one.']);
        }

        return redirect()->route('login')->with('success', 'Your password was changed. You can sign in now.');
    }
}

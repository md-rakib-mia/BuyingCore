<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Forced first-login change and voluntary change share one form. */
class PasswordChangeController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.change-password', ['forced' => (bool) $request->user()->must_change_password]);
    }

    public function update(ChangePasswordRequest $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        $user->forceFill([
            'password' => $request->validated('password'),
            'must_change_password' => false,
            'remember_token' => null,
        ])->save();

        // Other devices are signed out by AuthenticateSession (their stored password hash no longer matches);
        // this session stays valid because the middleware re-stores the new hash after this response.
        $request->session()->regenerate();

        $audit->log('auth.password_changed', $user, [], $user);

        return redirect()->to($user->homeUrl())
            ->with('success', 'Your password was changed.');
    }
}

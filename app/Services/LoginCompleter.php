<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Finalises every successful sign-in (after password verification and optional 2FA).
 */
class LoginCompleter
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function complete(Request $request, User $user, bool $remember): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->audit->log('auth.login', $user, ['two_factor' => $user->hasTwoFactor()], $user);

        $intended = (string) $request->session()->pull('url.intended', '');

        if ($intended !== '' && $this->isIntendedAllowedForRole($intended, $user)) {
            return redirect()->to($intended);
        }

        return redirect()->to($user->homeUrl());
    }

    /**
     * Prevent cross-role 403 redirects (e.g., a supplier signing in after visiting /admin).
     */
    private function isIntendedAllowedForRole(string $url, User $user): bool
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');

        if (str_starts_with($path, '/admin')) {
            return $user->isPrivileged();
        }

        if (str_starts_with($path, '/supplier')) {
            return $user->role === User::ROLE_SUPPLIER;
        }

        if (str_starts_with($path, '/account')) {
            return $user->isCustomer();
        }

        return true;
    }
}
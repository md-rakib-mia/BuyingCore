<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Validation\Rules\Password;

class PasswordRules
{
    public const PRIVILEGED_MIN = 12;

    /** 12+ characters for anyone who can open the admin panel, otherwise the app default. */
    public static function forUser(?User $user): Password
    {
        if ($user !== null && ($user->isPrivileged() || $user->isSupplier())) {
            return self::privileged();
        }

        return Password::defaults();
    }

    public static function privileged(): Password
    {
        return Password::min(self::PRIVILEGED_MIN)->letters()->mixedCase()->numbers();
    }
}

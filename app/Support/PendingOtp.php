<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The account that is part-way through an OTP step (registration verification).
 *
 * Security contract: the OTP verify and resend endpoints act ONLY on the user held here, in the
 * server-side session. They never accept an email address or user id from the request, so a
 * third party cannot probe which addresses are registered or burn another user's attempts.
 */
final class PendingOtp
{
    private const KEY = 'otp.pending';

    public static function begin(Request $request, User $user, string $purpose): void
    {
        $request->session()->put(self::KEY, [
            'user_id' => $user->getKey(),
            'purpose' => $purpose,
        ]);
    }

    public static function userId(Request $request): ?int
    {
        $id = $request->session()->get(self::KEY.'.user_id');

        return is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : null;
    }

    public static function purpose(Request $request): ?string
    {
        $purpose = $request->session()->get(self::KEY.'.purpose');

        return is_string($purpose) ? $purpose : null;
    }

    public static function user(Request $request): ?User
    {
        $id = self::userId($request);

        return $id === null ? null : User::query()->find($id);
    }

    public static function clear(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}

<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * An account that has typed the right password and now owes a two-factor code.
 *
 * The user is NOT signed in while this is held. The challenge endpoints act only on the user stored
 * here, in the server-side session, and never accept an id or email from the request. The hold
 * expires after a few minutes.
 */
final class PendingTwoFactor
{
    private const KEY = 'two_factor.pending';

    public static function begin(Request $request, User $user, bool $remember): void
    {
        $request->session()->put(self::KEY, [
            'user_id' => $user->getKey(),
            'remember' => $remember,
            'expires_at' => now()->addMinutes((int) config('buyingcore.two_factor.challenge_minutes'))->getTimestamp(),
        ]);
    }

    public static function userId(Request $request): ?int
    {
        $data = $request->session()->get(self::KEY);

        if (! is_array($data) || ! isset($data['user_id'], $data['expires_at']) || $data['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        return (int) $data['user_id'];
    }

    public static function user(Request $request): ?User
    {
        $id = self::userId($request);

        return $id === null ? null : User::query()->find($id);
    }

    public static function remember(Request $request): bool
    {
        return (bool) $request->session()->get(self::KEY.'.remember', false);
    }

    public static function clear(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}

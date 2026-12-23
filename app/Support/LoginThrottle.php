<?php

namespace App\Support;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Failed-login throttle per (login identifier + IP).
 *
 * Window-based: only FAILED attempts are counted, and the counter expires on its own after
 * `buyingcore.login.decay_seconds`. A successful login clears it. Because the key includes the
 * IP, an attacker cannot lock the real owner of an account out from another address.
 */
class LoginThrottle
{
    public function __construct(private readonly RateLimiter $limiter)
    {
    }

    public function key(Request $request, string $login): string
    {
        return 'login-fail:'.sha1(mb_strtolower(trim($login))).'|'.$request->ip();
    }

    /**
     * Second, looser ceiling per account regardless of IP, so guessing spread over many addresses is also slowed.
     * Accent-folded, so "admin" and "admín" (equal under the MySQL collation) share one counter.
     * Trade-off: someone who knows an identifier can block sign-in for it for one window; the reset link still works.
     */
    public function accountKey(string $login): string
    {
        return 'login-fail-acct:'.sha1(Str::ascii(mb_strtolower(trim($login))));
    }

    public function tooManyAttempts(Request $request, string $login): bool
    {
        return $this->limiter->tooManyAttempts($this->key($request, $login), (int) config('buyingcore.login.max_attempts'))
            || $this->limiter->tooManyAttempts($this->accountKey($login), max(1, (int) config('buyingcore.login.account_max_attempts', 30)));
    }

    public function secondsRemaining(Request $request, string $login): int
    {
        return max($this->limiter->availableIn($this->key($request, $login)), $this->limiter->availableIn($this->accountKey($login)));
    }

    public function hit(Request $request, string $login): void
    {
        $decay = (int) config('buyingcore.login.decay_seconds');
        $this->limiter->hit($this->key($request, $login), $decay);
        $this->limiter->hit($this->accountKey($login), $decay);
    }

    public function clear(Request $request, string $login): void
    {
        $this->limiter->clear($this->key($request, $login));
        $this->limiter->clear($this->accountKey($login));
    }
}

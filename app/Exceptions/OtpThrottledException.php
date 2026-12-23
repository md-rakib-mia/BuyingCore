<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A new one-time code was requested before the resend interval passed.
 * The message is written for end users and is safe to display.
 */
class OtpThrottledException extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct("Please wait {$retryAfter} seconds before requesting another code.");
    }

    /** Expected, user-caused condition: keep it out of the error log. */
    public function report(): bool
    {
        return true;
    }

    public function render(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 429)
                ->header('Retry-After', (string) $this->retryAfter);
        }

        return back()->withInput()->with('error', $this->getMessage());
    }
}

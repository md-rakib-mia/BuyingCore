<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict a route group to one or more roles: ->middleware('role:owner_admin,admin,staff').
 *
 * Runs after "auth". A missing or non-matching role is a 403 (the user is known but not allowed).
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->hasRole(...$roles)) {
            abort(403);
        }

        return $next($request);
    }
}

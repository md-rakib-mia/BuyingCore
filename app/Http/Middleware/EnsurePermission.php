<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Require a module permission: ->middleware('permission:orders'). Several permissions mean
 * "any of these": ->middleware('permission:invoices,payments').
 *
 * The rules (Owner Admin = all, Admin = all except owner-only, Staff = granted modules)
 * live in User::hasPermission(), so there is a single definition of who may do what.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user === null || $permissions === []) {
            abort(403);
        }

        foreach ($permissions as $permission) {
            if ($user->hasPermission($permission)) {
                return $next($request);
            }
        }

        abort(403);
    }
}

<?php

namespace App\Http\Middleware;

use App\Exceptions\BusinessRuleException;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Ensures the authenticated user is active and holds one of the allowed roles.
     *
     * Usage: ->middleware('role:admin') or ->middleware('role:admin,doctor')
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            throw new AuthenticationException('Unauthenticated.');
        }

        if (! $user->is_active) {
            throw new BusinessRuleException(
                'Your account is inactive. Please contact an administrator.',
                'USER_INACTIVE',
                403,
            );
        }

        if ($roles !== [] && ! in_array($user->role->value, $roles, true)) {
            abort(403, 'This action is unauthorized.');
        }

        return $next($request);
    }
}

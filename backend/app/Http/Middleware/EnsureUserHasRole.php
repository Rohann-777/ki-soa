<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contrôle grossier par rôle, appliqué à un groupe de routes.
 * Usage : ->middleware('role:manager,technician')
 *
 * Le contrôle fin (cette ressource, cette action) est fait par les Policies.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $role = $request->user()?->role?->value;

        if (! in_array($role, $roles, true)) {
            abort(403, "Votre rôle ne permet pas d'accéder à cette fonctionnalité.");
        }

        return $next($request);
    }
}

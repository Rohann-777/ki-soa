<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuse l'accès à un compte désactivé, ou dont l'exploitation est suspendue,
 * même s'il possède encore un jeton valide émis avant la désactivation.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->canAccessPlatform()) {
            abort(403, 'Ce compte ou son exploitation est désactivé.');
        }

        return $next($request);
    }
}

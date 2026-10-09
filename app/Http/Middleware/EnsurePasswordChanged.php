<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mot de passe temporaire : changement obligatoire avant tout accès (ADM-02). */
class EnsurePasswordChanged
{
    private const ALLOWED = ['security.password.forced', 'security.password.forced.update', 'verification.*', 'logout', 'session.ping'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            return redirect()->route('security.password.forced');
        }

        return $next($request);
    }
}

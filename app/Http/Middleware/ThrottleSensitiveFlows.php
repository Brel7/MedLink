<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limites de débit sur des routes de Fortify qui n'en ont pas :
 * - confirmation du mot de passe : 5 échecs par minute et par utilisateur (protection d'une session volée) ;
 * - mot de passe oublié et réinitialisation : 5 demandes par minute et par IP (CDC §4.6).
 */
class ThrottleSensitiveFlows
{
    private const MAX_ATTEMPTS = 5;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->routeIs('password.confirm.store') && $request->user() !== null) {
            // Les échecs sont comptés par FortifyServiceProvider::confirmPassword().
            abort_if(RateLimiter::tooManyAttempts('password-confirm|'.$request->user()->id, self::MAX_ATTEMPTS), 429);
        }

        if ($request->routeIs('password.email', 'password.update')) {
            $key = 'password-reset|'.$request->ip();
            abort_if(RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS), 429);
            RateLimiter::hit($key, 60);
        }

        return $next($request);
    }
}

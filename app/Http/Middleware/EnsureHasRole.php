<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compte créé par l'administratif, en attente d'un rôle attribué par le DSI (ADM-02, DSI-01) :
 * il ne voit que la page d'attente, la déconnexion, les étapes de sécurité obligatoires et les
 * paramètres de son propre compte (profil, mot de passe, double authentification), sans donnée métier.
 */
class EnsureHasRole
{
    private const ALLOWED = [
        'compte.en-attente', 'logout', 'session.ping', 'verification.*',
        'security.password.forced', 'security.password.forced.update',
        'profile.*', 'security.edit', 'user-password.*', 'settings.*', 'appearance.*',
        'password.confirm*', 'two-factor.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->primaryRole() === null && ! $request->routeIs(...self::ALLOWED)) {
            return redirect()->route('compte.en-attente');
        }

        return $next($request);
    }
}

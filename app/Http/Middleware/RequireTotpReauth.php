<?php

namespace App\Http\Middleware;

use App\Administration\ReauthentificationTotp;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Actions sensibles du DSI (rôles, MFA, seuils d'alerte, maintenance) : sans code TOTP saisi depuis moins
 * de 5 minutes, on passe par la confirmation, puis on revient à la page (l'action est à refaire).
 */
class RequireTotpReauth
{
    public function __construct(private readonly ReauthentificationTotp $reauth) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->reauth->valide()) {
            return $next($request);
        }

        if ($request->isMethod('GET')) {
            return redirect()->guest(route('dsi.reauth.show'));
        }

        $request->session()->put('url.intended', url()->previous());

        return redirect()->route('dsi.reauth.show');
    }
}

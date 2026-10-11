<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Déconnexion (spec SP5 R5, R6) : sur un poste partagé, la page suivante efface la clé de l'historique chiffré,
 * si bien que « Précédent » ne réaffiche ni un mot de passe temporaire ni un code d'activation.
 */
class DeconnexionResponse implements LogoutResponse
{
    public function toResponse($request): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        Inertia::clearHistory();

        return redirect(Fortify::redirects('logout', '/'));
    }
}

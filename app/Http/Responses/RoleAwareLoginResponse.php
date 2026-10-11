<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Throwable;

/**
 * Après connexion (avec ou sans 2FA), chaque rôle arrive dans son espace. La page demandée avant la
 * connexion n'est rouverte que si ce compte y a accès : sur un poste partagé, un praticien qui se connecte
 * après une secrétaire n'est pas renvoyé sur une page administrative qui lui répondrait 403.
 */
class RoleAwareLoginResponse implements LoginResponse, TwoFactorLoginResponse
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return new JsonResponse(['two_factor' => false]);
        }

        $user = $request->user();
        $role = $user?->primaryRole();
        $demandee = $request->session()->pull('url.intended');

        if ($user !== null && is_string($demandee) && $this->accessible($demandee, $user)) {
            // Chemin seulement : on reste sur l'hôte de l'application, quel que soit celui mémorisé.
            $chemin = (string) (parse_url($demandee, PHP_URL_PATH) ?: '/');
            $requete = parse_url($demandee, PHP_URL_QUERY);

            return redirect()->to(is_string($requete) && $requete !== '' ? "{$chemin}?{$requete}" : $chemin);
        }

        return redirect()->to($role !== null ? route($role->homeRoute()) : route('dashboard'));
    }

    /** La page existe-t-elle, et ses middlewares de rôle et de permission laissent-ils passer ce compte ? */
    private function accessible(string $url, User $user): bool
    {
        try {
            $route = app('router')->getRoutes()->match(Request::create($url, 'GET'));
        } catch (Throwable) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (! is_string($middleware)) {
                continue;
            }

            // Syntaxe spatie : « role:a|b » ou « role:a,garde ».
            [$nom, $valeur] = array_pad(explode(':', $middleware, 2), 2, '');
            $attendus = explode('|', explode(',', $valeur)[0]);

            if ($nom === 'role' && ! $user->hasAnyRole($attendus)) {
                return false;
            }
            if ($nom === 'permission' && ! $user->hasAnyPermission($attendus)) {
                return false;
            }
        }

        return true;
    }
}

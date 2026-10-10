<?php

namespace App\Administration;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Garde-fou (spec SP5 R3) : le dernier DSI actif ne peut être ni désactivé ni privé de son rôle,
 * sinon plus personne ne pourrait administrer les rôles et le MFA.
 * À appeler dans la transaction de l'action : les comptes DSI actifs sont verrouillés jusqu'à sa fin,
 * si bien que deux actions simultanées ne peuvent pas retirer chacune « l'avant-dernier ».
 */
final class DernierDsi
{
    public static function proteger(User $cible): void
    {
        $actifs = User::role(Role::Dsi->value)
            ->where('status', UserStatus::Active)
            ->lockForUpdate()
            ->pluck('users.id');

        if ($actifs->contains($cible->id) && $actifs->count() <= 1) {
            throw new AuthorizationException('Le dernier administrateur (DSI) actif doit le rester.');
        }
    }
}

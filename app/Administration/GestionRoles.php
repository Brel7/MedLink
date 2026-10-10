<?php

namespace App\Administration;

use App\Auth\SessionRevoker;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Rôles et MFA par le DSI (DSI-01, spec SP5 R1, R3, R4). Un compte du personnel a au plus un rôle ;
 * toute modification ferme ses sessions, pour qu'il se reconnecte avec ses nouveaux droits.
 */
final class GestionRoles
{
    public function __construct(private readonly SessionRevoker $sessions) {}

    public function attribuer(User $cible, Role $role, User $acteur): void
    {
        $this->verifierCible($cible, $acteur);
        if ($role === Role::Patient) {
            throw new AuthorizationException('Le rôle patient naît de l’activation, jamais d’une attribution.');
        }
        $ancien = $cible->primaryRole();

        DB::transaction(function () use ($cible, $role, $ancien) {
            // Retirer le rôle DSI du dernier DSI actif reviendrait à le lui enlever.
            if ($ancien === Role::Dsi && $role !== Role::Dsi) {
                DernierDsi::proteger($cible);
            }
            $cible->syncRoles([$role->value]);
        });

        $this->sessions->revokeAll($cible);
        audit()->record('role.assigned', $cible, context: ['user_id' => $cible->id, 'role' => $role->value, 'ancien_role' => $ancien?->value]);
    }

    public function retirer(User $cible, User $acteur): void
    {
        $this->verifierCible($cible, $acteur);
        $ancien = $cible->primaryRole();

        DB::transaction(function () use ($cible, $ancien) {
            if ($ancien === Role::Dsi) {
                DernierDsi::proteger($cible);
            }
            $cible->syncRoles([]);
        });

        $this->sessions->revokeAll($cible);
        audit()->record('role.revoked', $cible, context: ['user_id' => $cible->id, 'ancien_role' => $ancien?->value]);
    }

    public function reinitialiserMfa(User $cible, User $acteur): void
    {
        $this->verifierCible($cible, $acteur);

        $cible->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $this->sessions->revokeAll($cible);
        audit()->record('mfa.reset', $cible, context: ['user_id' => $cible->id]);
    }

    /** Ni soi-même, ni un compte patient (spec SP5 R1, R3). */
    private function verifierCible(User $cible, User $acteur): void
    {
        if ($cible->is($acteur)) {
            throw new AuthorizationException('Action impossible sur son propre compte.');
        }
        if ($cible->primaryRole() === Role::Patient) {
            throw new AuthorizationException('Les comptes patients ne relèvent pas de cet écran.');
        }
    }
}

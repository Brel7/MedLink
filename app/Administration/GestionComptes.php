<?php

namespace App\Administration;

use App\Auth\SessionRevoker;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie des comptes par le personnel administratif (ADM-02, spec SP5 R2 à R5).
 * Aucun compte n'est supprimé (RG-07) ; les rôles et le MFA relèvent du DSI (GestionRoles).
 */
final class GestionComptes
{
    public function __construct(private readonly SessionRevoker $sessions) {}

    /**
     * Crée un compte du personnel sans rôle. Le mot de passe temporaire n'est rendu qu'ici, une seule fois.
     *
     * @return array{0: User, 1: string}
     */
    public function creer(string $nom, string $email): array
    {
        $motDePasse = MotDePasseTemporaire::generer();

        $user = new User;
        $user->forceFill([
            'name' => $nom,
            'email' => mb_strtolower($email),
            'password' => $motDePasse,
            'must_change_password' => true,
            // Adresse fournie par l'établissement : sans cela, même le changement de mot de passe serait bloqué.
            'email_verified_at' => now(),
        ])->save();

        audit()->record('account.created', $user, context: ['user_id' => $user->id]);

        return [$user, $motDePasse];
    }

    public function desactiver(User $cible, User $acteur): void
    {
        $this->refuserSurSoi($cible, $acteur);

        DB::transaction(function () use ($cible) {
            DernierDsi::proteger($cible);
            $cible->deactivate();
        });
    }

    public function reactiver(User $cible, User $acteur): void
    {
        $this->refuserSurSoi($cible, $acteur);

        $cible->forceFill(['status' => UserStatus::Active])->save();

        audit()->record('account.reactivated', $cible, context: ['user_id' => $cible->id]);
    }

    /** Remplace le mot de passe, lève le verrouillage et ferme les sessions (spec SP5 R4). */
    public function nouveauMotDePasse(User $cible, User $acteur): string
    {
        $this->refuserSurSoi($cible, $acteur);

        $motDePasse = MotDePasseTemporaire::generer();

        $cible->forceFill([
            'password' => $motDePasse,
            'must_change_password' => true,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        $this->sessions->revokeAll($cible);

        audit()->record('account.temporary_password_issued', $cible, context: ['user_id' => $cible->id]);

        return $motDePasse;
    }

    private function refuserSurSoi(User $cible, User $acteur): void
    {
        if ($cible->is($acteur)) {
            throw new AuthorizationException('Action impossible sur son propre compte.');
        }
    }
}

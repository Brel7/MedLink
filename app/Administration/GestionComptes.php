<?php

namespace App\Administration;

use App\Audit\AuditResult;
use App\Auth\SessionRevoker;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle de vie des comptes par le personnel administratif (ADM-02, spec SP5 R2 à R5).
 * Aucun compte n'est supprimé (RG-07) ; les rôles et le MFA relèvent du DSI (GestionRoles).
 */
final class GestionComptes
{
    private const MESSAGES_REFUS = [
        'patient' => 'Un patient réinitialise son mot de passe par email ou reçoit un nouveau code d’activation à l’accueil.',
        'second_facteur_absent' => 'Le second facteur de ce compte n’est pas enrôlé : le titulaire réinitialise son mot de passe par email.',
    ];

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

    /**
     * Motif pour lequel l'administratif ne peut pas remettre de mot de passe temporaire à ce compte, ou null.
     * Séparation des tâches (spec SP5 R2) : connaître le mot de passe d'un patient, ou d'un membre du personnel
     * dont le second facteur n'est pas enrôlé, permettrait de prendre son compte et d'accéder au contenu médical.
     */
    public function refusMotDePasse(User $cible): ?string
    {
        $role = $cible->primaryRole();

        return match (true) {
            $role === Role::Patient => 'patient',
            $role !== null && $cible->two_factor_confirmed_at === null => 'second_facteur_absent',
            default => null,
        };
    }

    /** Remplace le mot de passe, lève le verrouillage et ferme les sessions (spec SP5 R4). */
    public function nouveauMotDePasse(User $cible, User $acteur): string
    {
        $this->refuserSurSoi($cible, $acteur);

        $refus = $this->refusMotDePasse($cible);
        if ($refus !== null) {
            audit()->record('account.temporary_password_issued', $cible, AuditResult::Denied, ['user_id' => $cible->id, 'motif' => $refus]);

            throw ValidationException::withMessages(['compte' => self::MESSAGES_REFUS[$refus]]);
        }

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

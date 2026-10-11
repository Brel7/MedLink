<?php

namespace Database\Factories;

use App\Audit\AuditResult;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Lignes de journal pour les tests : le journal n'accepte que des INSERT, la date se fixe donc à la création
 * (`->state(['created_at' => …])`), jamais après coup.
 *
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    protected $model = AuditLog::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'action' => 'auth.login',
            'subject_type' => null,
            'subject_id' => null,
            'ip' => fake()->ipv4(),
            'user_agent' => 'Pest',
            'result' => AuditResult::Success,
            'context' => [],
            'created_at' => now(),
        ];
    }

    public function par(User $user): static
    {
        return $this->state(['user_id' => $user->id]);
    }

    /** Échec de connexion sur un compte existant (même forme que Fortify) : sans auteur, le compte est le sujet. */
    public function connexionEchouee(User $compte): static
    {
        return $this->state([
            'user_id' => null,
            'action' => 'auth.login_failed',
            'subject_type' => $compte->getMorphClass(),
            'subject_id' => (string) $compte->id,
            'result' => AuditResult::Failed,
            'context' => ['reason' => 'wrong_password'],
        ]);
    }

    /** Consultation d'un dossier par un praticien (même forme que le contrôleur). */
    public function dossierConsulte(Patient|int $patient, ?User $par = null): static
    {
        $id = $patient instanceof Patient ? $patient->id : $patient;

        return $this->state([
            'user_id' => $par?->id,
            'action' => 'dossier.viewed',
            'subject_type' => (new Patient)->getMorphClass(),
            'subject_id' => (string) $id,
            'context' => ['patient_id' => $id],
        ]);
    }
}

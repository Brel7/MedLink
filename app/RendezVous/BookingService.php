<?php

namespace App\RendezVous;

use App\Agenda\ExclusionViolation;
use App\Agenda\Slot;
use App\Agenda\SlotCalculator;
use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Enums\UserStatus;
use App\Models\Clinique;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RendezVous;
use App\Models\User;
use App\Notifications\RendezVous\RendezVousConfirme;
use App\Notifications\RendezVous\RendezVousParLeStandard;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Seul point d'écriture des rendez-vous (patient, praticien, standard). RG-01 tient même face à des
 * requêtes simultanées : la ligne du dossier est verrouillée, le créneau revérifié, et PostgreSQL
 * refuse en dernier recours deux rendez-vous qui se chevauchent.
 */
class BookingService
{
    public function __construct(
        private readonly SlotCalculator $slots,
        private readonly BookingRules $rules,
    ) {}

    public function reserver(
        Patient $patient,
        Praticien $praticien,
        Clinique $clinique,
        CarbonImmutable $debut,
        ?string $motif,
        User $auteur,
        ?RendezVous $remplace = null,
    ): RendezVous {
        $role = $auteur->primaryRole() ?? abort(403);
        $now = CarbonImmutable::now();

        if ($role === Role::Patient && ! $this->rules->delaiMinimumRespecte($debut, $now)) {
            throw $this->refus('Ce créneau commence dans moins d’une heure : il ne peut plus être réservé en ligne.');
        }

        try {
            $rdv = DB::transaction(function () use ($patient, $praticien, $clinique, $debut, $motif, $auteur, $remplace, $role, $now) {
                Patient::query()->whereKey($patient->id)->lockForUpdate()->first();

                // L'ancien rendez-vous est libéré d'abord : le nouveau créneau peut chevaucher l'ancien.
                $remplace?->update(['statut' => StatutRendezVous::Annule, 'annule_par' => $role, 'annule_le' => $now]);

                $futurs = RendezVous::query()->where('patient_id', $patient->id)->confirmes()->futurs()->count();
                if ($this->rules->limiteAtteinte($futurs)) {
                    $max = (int) config('medlink.rendez_vous.max_futurs');
                    throw $this->refus($role === Role::Patient
                        ? "Vous avez déjà {$max} rendez-vous à venir. Annulez-en un pour en réserver un autre."
                        : "Ce patient a déjà {$max} rendez-vous à venir.");
                }

                $duree = $praticien->specialite->duree_minutes;
                if (! $this->creneauPropose($praticien, $clinique, $debut, $duree)) {
                    throw $this->refus('Ce créneau n’est plus disponible. Choisissez-en un autre.');
                }

                $motif = $motif !== null ? trim($motif) : null;

                return RendezVous::create([
                    'patient_id' => $patient->id,
                    'praticien_id' => $praticien->id,
                    'clinique_id' => $clinique->id,
                    'debut' => $debut,
                    'fin' => $debut->addMinutes($duree),
                    'motif' => $motif === '' ? null : $motif,
                    'statut' => StatutRendezVous::Confirme,
                    'reserve_par_user_id' => $auteur->id,
                    'remplace_id' => $remplace?->id,
                ]);
            });
        } catch (QueryException $e) {
            if (! ExclusionViolation::isExclusion($e)) {
                throw $e;
            }

            throw $this->refus(match (ExclusionViolation::constraint($e)) {
                'rendez_vous_patient_no_overlap' => $role === Role::Patient
                    ? 'Vous avez déjà un rendez-vous à cette heure-là.'
                    : 'Ce patient a déjà un rendez-vous à cette heure-là.',
                default => 'Ce créneau vient d’être réservé. Choisissez-en un autre.',
            });
        }

        audit()->record($remplace ? 'rendez_vous.moved' : 'rendez_vous.created', $rdv, context: [
            ...$this->contexte($rdv, $role),
            ...($remplace ? ['ancien_id' => $remplace->id] : []),
        ]);

        if ($remplace === null) {
            $this->notifierPatient($rdv, new RendezVousConfirme($rdv));
        }

        if ($role === Role::Administratif) {
            $praticien->user->notify(new RendezVousParLeStandard($rdv));
        }

        return $rdv;
    }

    /** Le créneau [debut, debut + durée) fait-il partie des créneaux libres calculés ? */
    private function creneauPropose(Praticien $praticien, Clinique $clinique, CarbonImmutable $debut, int $duree): bool
    {
        return $this->slots->slots(collect([$praticien]), $debut, $debut->addMinutes($duree), $clinique)
            ->contains(fn (Slot $slot) => $slot->start->equalTo($debut) && $slot->cliniqueId === $clinique->id);
    }

    /** @return array<string, mixed> */
    private function contexte(RendezVous $rdv, Role $role): array
    {
        return [
            'role' => $role->value,
            'praticien_id' => $rdv->praticien_id,
            'clinique_id' => $rdv->clinique_id,
            'debut' => $rdv->debut->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String(),
        ];
    }

    /** Un dossier sans compte, ou dont le compte est désactivé, ne reçoit rien (contact par téléphone). */
    private function notifierPatient(RendezVous $rdv, object $notification): void
    {
        $compte = $rdv->patient->user;

        if ($compte !== null && $compte->status === UserStatus::Active) {
            $compte->notify($notification);
        }
    }

    private function refus(string $message): ValidationException
    {
        return ValidationException::withMessages(['debut' => $message]);
    }
}

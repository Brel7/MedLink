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
use App\Notifications\RendezVous\AlerteAnnulation;
use App\Notifications\RendezVous\MessageRendezVous;
use App\Notifications\RendezVous\RendezVousAnnule;
use App\Notifications\RendezVous\RendezVousConfirme;
use App\Notifications\RendezVous\RendezVousDeplace;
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
                abort_if($remplace !== null && ! $this->liberer($remplace, $role, $now), 403);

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

    /**
     * Annulation (PAT-06, PRA-08, ADM-07). Le patient est tenu par le délai de 24 h (RG-02) ; le
     * praticien est alerté (PRA-07) ; le patient est prévenu quand ce n'est pas lui qui annule.
     */
    public function annuler(RendezVous $rdv, User $auteur): void
    {
        $role = $auteur->primaryRole() ?? abort(403);
        $now = CarbonImmutable::now();
        $this->autoriser($rdv, $role, $now);

        // Mise à jour conditionnelle : deux annulations simultanées ne notifient qu'une fois.
        abort_unless(DB::transaction(fn () => $this->liberer($rdv, $role, $now)), 403);
        $rdv->refresh();

        audit()->record('rendez_vous.cancelled', $rdv, context: $this->contexte($rdv, $role));

        if ($role !== Role::Praticien) {
            $rdv->praticien->user->notify(new AlerteAnnulation($rdv, $role));
        }

        if ($role !== Role::Patient) {
            $this->notifierPatient($rdv, new RendezVousAnnule($rdv, $role, $role === Role::Praticien ? $this->propositions($rdv, $now) : []));
        }
    }

    /**
     * Report (PAT-06, PRA-08) : même praticien, même motif ; un seul email « déplacé ». Le praticien
     * garde la clinique choisie par le patient, souvent celle de sa ville.
     */
    public function reporter(RendezVous $rdv, Clinique $clinique, CarbonImmutable $debut, User $auteur): RendezVous
    {
        $role = $auteur->primaryRole() ?? abort(403);
        $this->autoriser($rdv, $role, CarbonImmutable::now());

        if ($role === Role::Praticien && $clinique->id !== $rdv->clinique_id) {
            throw $this->refus('Le rendez-vous reste dans la clinique choisie par le patient : proposez-lui un créneau de cette clinique, ou annulez-le.');
        }

        $nouveau = $this->reserver($rdv->patient, $rdv->praticien, $clinique, $debut, $rdv->motif, $auteur, $rdv);
        $this->notifierPatient($nouveau, new RendezVousDeplace($nouveau, $rdv->refresh()));

        return $nouveau;
    }

    /** Rendez-vous confirmé dont l'heure est passée, sans le patient (statistiques d'absentéisme, OBJ-5). */
    public function marquerNonHonore(RendezVous $rdv, User $auteur): void
    {
        $role = $auteur->primaryRole() ?? abort(403);
        $now = CarbonImmutable::now();

        $modifie = $role === Role::Praticien && RendezVous::query()
            ->whereKey($rdv->id)
            ->where('statut', StatutRendezVous::Confirme->value)
            ->where('debut', '<=', $now->utc())
            ->update(['statut' => StatutRendezVous::NonHonore->value, 'updated_at' => $now->utc()]) === 1;

        abort_unless($modifie, 403);

        audit()->record('rendez_vous.no_show', $rdv->refresh(), context: $this->contexte($rdv, $role));
    }

    /** Le délai de 24 h a son propre message ; tout autre cas (passé, annulé, DSI) est un refus 403. */
    private function autoriser(RendezVous $rdv, Role $role, CarbonImmutable $now): void
    {
        if ($this->rules->modifiablePar($rdv, $role, $now)) {
            return;
        }

        if ($role === Role::Patient && $this->rules->modifiablePar($rdv, Role::Praticien, $now)) {
            throw $this->refus('Ce rendez-vous a lieu dans moins de 24 heures : contactez la clinique pour l’annuler ou le déplacer.');
        }

        abort(403);
    }

    /** Annule le rendez-vous s'il est encore confirmé ; faux s'il a été modifié entre-temps. */
    private function liberer(RendezVous $rdv, Role $role, CarbonImmutable $now): bool
    {
        return RendezVous::query()
            ->whereKey($rdv->id)
            ->where('statut', StatutRendezVous::Confirme->value)
            ->update([
                'statut' => StatutRendezVous::Annule->value,
                'annule_par' => $role->value,
                'annule_le' => $now->utc(),
                'updated_at' => $now->utc(),
            ]) === 1;
    }

    /** @return list<string> Les 3 prochains créneaux libres du praticien, hors créneau annulé. */
    private function propositions(RendezVous $rdv, CarbonImmutable $now): array
    {
        $praticien = $rdv->praticien;

        return array_values($this->slots->slots(collect([$praticien]), $now, $now->addWeeks((int) config('medlink.agenda.horizon_weeks')))
            ->filter(fn (Slot $slot) => $this->rules->delaiMinimumRespecte($slot->start, $now) && ! $slot->start->equalTo($rdv->debut))
            ->take(3)
            ->map(fn (Slot $slot) => MessageRendezVous::creneau($slot->start, (string) $praticien->cliniques->firstWhere('id', $slot->cliniqueId)?->nom))
            ->all());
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

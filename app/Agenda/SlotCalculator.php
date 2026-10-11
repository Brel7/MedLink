<?php

namespace App\Agenda;

use App\Enums\UserStatus;
use App\Models\Absence;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Fermeture;
use App\Models\Praticien;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Source unique des créneaux (spec §2) : la semaine type découpée selon la durée de la spécialité,
 * moins les absences, les fermetures, ce qui est désactivé ; puis, pour les créneaux réservables,
 * moins les rendez-vous confirmés, le passé et au-delà de l'horizon. Seuls les rendez-vous sont
 * stockés, pas les créneaux.
 *
 * Limite : la grille d'une période passée est calculée avec les disponibilités actuelles, qui n'ont
 * pas d'historique ; un changement d'horaire récent déforme donc les créneaux ouverts d'avant.
 */
class SlotCalculator
{
    /**
     * Créneaux réservables : libres, à venir et dans l'horizon de réservation.
     *
     * @param  Collection<int, Praticien>  $praticiens
     * @param  CarbonImmutable  $to  Exclusive ; ramenée à l'horizon de réservation.
     * @return Collection<int, Slot>
     */
    public function slots(Collection $praticiens, CarbonImmutable $from, CarbonImmutable $to, ?Clinique $clinique = null): Collection
    {
        $timezone = (string) config('medlink.agenda.timezone');
        $now = CarbonImmutable::now($timezone);
        $from = $from->setTimezone($timezone);
        $to = $to->setTimezone($timezone)->min($now->addWeeks((int) config('medlink.agenda.horizon_weeks')));

        $ouverts = $this->ouverts($praticiens, $from, $to, $clinique)
            ->reject(fn (Slot $slot) => $slot->start->lessThan($now));

        if ($ouverts->isEmpty()) {
            return collect();
        }

        // Un rendez-vous occupe le praticien quelle que soit la clinique (RG-01).
        $rendezVous = RendezVous::query()
            ->confirmes()
            ->whereIn('praticien_id', $ouverts->map(fn (Slot $slot) => $slot->praticienId)->unique()->values()->all())
            // Bornes converties en UTC : une date liée sans son décalage serait lue comme UTC par PostgreSQL.
            ->where('debut', '<', $to->utc())
            ->where('fin', '>', $from->utc())
            ->get()
            ->groupBy('praticien_id');

        return $ouverts
            ->reject(fn (Slot $slot) => $rendezVous->get($slot->praticienId, collect())
                ->contains(fn (RendezVous $rdv) => $slot->start->lessThan($rdv->fin) && $slot->end->greaterThan($rdv->debut)))
            ->values();
    }

    /**
     * Créneaux ouverts : la grille complète (disponibilités moins absences, fermetures et ce qui est
     * désactivé), sans retirer les rendez-vous ni le passé, et sans horizon. Sert au taux de remplissage.
     *
     * @param  Collection<int, Praticien>  $praticiens
     * @param  CarbonImmutable  $to  Exclusive.
     * @return Collection<int, Slot>
     */
    public function ouverts(Collection $praticiens, CarbonImmutable $from, CarbonImmutable $to, ?Clinique $clinique = null): Collection
    {
        $timezone = (string) config('medlink.agenda.timezone');
        $from = $from->setTimezone($timezone);
        $to = $to->setTimezone($timezone);

        if ($praticiens->isEmpty() || $from->greaterThanOrEqualTo($to)) {
            return collect();
        }

        $praticiens = Praticien::query()
            ->whereKey($praticiens->map(fn (Praticien $praticien) => $praticien->getKey())->all())
            ->with([
                'user',
                'specialite',
                'disponibilites' => fn ($query) => $query
                    ->when($clinique, fn (Builder $q) => $q->where('clinique_id', $clinique?->id))
                    ->with('clinique'),
                // Bornes converties en UTC : une date liée sans son décalage serait lue comme UTC par PostgreSQL.
                'absences' => fn ($query) => $query->where('debut', '<', $to->utc())->where('fin', '>', $from->utc()),
            ])
            ->get();

        $fermetures = Fermeture::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->map(fn (Fermeture $fermeture) => $fermeture->clinique_id.'|'.$fermeture->date->toDateString())
            ->flip();

        /** @var Collection<int, Slot> $slots */
        $slots = collect();

        foreach ($praticiens as $praticien) {
            if ($praticien->user->status !== UserStatus::Active || ! $praticien->specialite->active) {
                continue;
            }

            $duree = $praticien->specialite->duree_minutes;

            for ($jour = $from->startOfDay(); $jour->lessThan($to); $jour = $jour->addDay()) {
                foreach ($praticien->disponibilites as $plage) {
                    if ($plage->jour_semaine !== $jour->dayOfWeekIso
                        || ! $plage->clinique->active
                        || $fermetures->has($plage->clinique_id.'|'.$jour->toDateString())) {
                        continue;
                    }

                    $slots->push(...$this->cut($plage, $jour, $duree, $praticien->absences, $from, $to));
                }
            }
        }

        return $slots
            ->sort(fn (Slot $a, Slot $b) => [$a->start->getTimestamp(), $a->praticienId] <=> [$b->start->getTimestamp(), $b->praticienId])
            ->values();
    }

    /**
     * @param  Collection<int, Absence>  $absences
     * @return list<Slot>
     */
    private function cut(
        Disponibilite $plage,
        CarbonImmutable $jour,
        int $duree,
        Collection $absences,
        CarbonImmutable $from,
        CarbonImmutable $to,
    ): array {
        $slots = [];

        for ($debut = $plage->debut_minutes; $debut + $duree <= $plage->fin_minutes; $debut += $duree) {
            $start = $jour->setTime(intdiv($debut, 60), $debut % 60);
            $end = $start->addMinutes($duree);

            if ($start->lessThan($from) || $start->greaterThanOrEqualTo($to)) {
                continue;
            }

            $absent = $absences->contains(fn (Absence $absence) => ($absence->clinique_id === null || $absence->clinique_id === $plage->clinique_id)
                && $start->lessThan($absence->fin)
                && $end->greaterThan($absence->debut));

            if (! $absent) {
                $slots[] = new Slot($start, $end, $plage->praticien_id, $plage->clinique_id);
            }
        }

        return $slots;
    }
}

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
 * moins les absences, les fermetures, les rendez-vous confirmés, ce qui est désactivé et le passé.
 * Seuls les rendez-vous sont stockés, pas les créneaux.
 */
class SlotCalculator
{
    /**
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
                // Un rendez-vous occupe le praticien quelle que soit la clinique (RG-01).
                'rendezVous' => fn ($query) => $query->confirmes()->where('debut', '<', $to->utc())->where('fin', '>', $from->utc()),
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

                    $slots->push(...$this->cut($plage, $jour, $duree, $praticien->absences, $praticien->rendezVous, $from, $to, $now));
                }
            }
        }

        return $slots
            ->sort(fn (Slot $a, Slot $b) => [$a->start->getTimestamp(), $a->praticienId] <=> [$b->start->getTimestamp(), $b->praticienId])
            ->values();
    }

    /**
     * @param  Collection<int, Absence>  $absences
     * @param  Collection<int, RendezVous>  $rendezVous
     * @return list<Slot>
     */
    private function cut(
        Disponibilite $plage,
        CarbonImmutable $jour,
        int $duree,
        Collection $absences,
        Collection $rendezVous,
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $now,
    ): array {
        $slots = [];

        for ($debut = $plage->debut_minutes; $debut + $duree <= $plage->fin_minutes; $debut += $duree) {
            $start = $jour->setTime(intdiv($debut, 60), $debut % 60);
            $end = $start->addMinutes($duree);

            if ($start->lessThan($from) || $start->greaterThanOrEqualTo($to) || $start->lessThan($now)) {
                continue;
            }

            $absent = $absences->contains(fn (Absence $absence) => ($absence->clinique_id === null || $absence->clinique_id === $plage->clinique_id)
                && $start->lessThan($absence->fin)
                && $end->greaterThan($absence->debut));

            $reserve = $rendezVous->contains(fn (RendezVous $rdv) => $start->lessThan($rdv->fin) && $end->greaterThan($rdv->debut));

            if (! $absent && ! $reserve) {
                $slots[] = new Slot($start, $end, $plage->praticien_id, $plage->clinique_id);
            }
        }

        return $slots;
    }
}

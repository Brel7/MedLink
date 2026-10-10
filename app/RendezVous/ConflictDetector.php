<?php

namespace App\RendezVous;

use App\Models\Absence;
use App\Models\Disponibilite;
use App\Models\Fermeture;
use App\Models\Praticien;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Rendez-vous confirmés à venir qui ne tiennent plus dans les disponibilités du praticien (PRA-03) :
 * plus de plage qui les couvre, absence ou fermeture ce jour-là, clinique ou spécialité désactivée,
 * clinique dont le praticien a été détaché. Ils restent confirmés : le praticien décide.
 */
final class ConflictDetector
{
    /** @return Collection<int, RendezVous> */
    public function pour(Praticien $praticien): Collection
    {
        $timezone = (string) config('medlink.agenda.timezone');
        $now = CarbonImmutable::now($timezone);

        $rendezVous = $praticien->rendezVous()->confirmes()->futurs()
            ->with(['clinique', 'patient'])
            ->orderBy('debut')
            ->get();

        if ($rendezVous->isEmpty()) {
            return $rendezVous;
        }

        $specialiteActive = (bool) $praticien->specialite()->value('active');
        $rattachees = $praticien->cliniques()->pluck('cliniques.id')->map(fn ($id) => (int) $id)->flip();
        $plages = $praticien->disponibilites()->get();
        $absences = $praticien->absences()->where('fin', '>', $now->utc())->get();
        $fermetures = Fermeture::query()
            ->whereIn('clinique_id', $rendezVous->pluck('clinique_id')->unique()->all())
            ->where('date', '>=', $now->toDateString())
            ->get()
            ->map(fn (Fermeture $fermeture) => $fermeture->clinique_id.'|'.$fermeture->date->toDateString())
            ->flip();

        return $rendezVous->filter(function (RendezVous $rdv) use ($timezone, $specialiteActive, $rattachees, $plages, $absences, $fermetures) {
            if (! $specialiteActive || ! $rdv->clinique->active || ! $rattachees->has($rdv->clinique_id)) {
                return true;
            }

            $debut = $rdv->debut->setTimezone($timezone);
            $fin = $rdv->fin->setTimezone($timezone);

            if ($fermetures->has($rdv->clinique_id.'|'.$debut->toDateString())) {
                return true;
            }

            $absent = $absences->contains(fn (Absence $absence) => ($absence->clinique_id === null || $absence->clinique_id === $rdv->clinique_id)
                && $absence->debut->lessThan($rdv->fin)
                && $absence->fin->greaterThan($rdv->debut));

            if ($absent) {
                return true;
            }

            $debutMinutes = $debut->hour * 60 + $debut->minute;
            $finMinutes = $fin->hour * 60 + $fin->minute;

            return ! $plages->contains(fn (Disponibilite $plage) => $plage->clinique_id === $rdv->clinique_id
                && $plage->jour_semaine === $debut->dayOfWeekIso
                && $plage->debut_minutes <= $debutMinutes
                && $finMinutes <= $plage->fin_minutes);
        })->values();
    }

    /**
     * Bandeau de l'agenda et des disponibilités : sans le motif, qui reste sur la fiche du rendez-vous.
     *
     * @return list<array{id: int, debut: string, cliniqueNom: string, patientNom: string}>
     */
    public function bandeau(Praticien $praticien): array
    {
        $timezone = (string) config('medlink.agenda.timezone');

        return array_values($this->pour($praticien)->map(fn (RendezVous $rdv) => [
            'id' => $rdv->id,
            'debut' => $rdv->debut->setTimezone($timezone)->toIso8601String(),
            'cliniqueNom' => $rdv->clinique->nom,
            'patientNom' => "{$rdv->patient->first_name} {$rdv->patient->last_name}",
        ])->all());
    }
}

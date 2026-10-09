<?php

namespace App\Agenda;

use App\Http\Requests\Agenda\AgendaRequest;
use App\Models\Absence;
use App\Models\Clinique;
use App\Models\Fermeture;
use App\Models\Praticien;
use Carbon\CarbonImmutable;

/**
 * Agenda unifié d'un praticien sur ses cliniques (PRA-02) : créneaux calculés, absences et
 * fermetures d'une semaine (à partir du lundi) ou d'un jour.
 */
class AgendaPresenter
{
    public function __construct(private readonly SlotCalculator $slots) {}

    /** @return array<string, mixed> */
    public function for(Praticien $praticien, string $vue, CarbonImmutable $date): array
    {
        $timezone = (string) config('medlink.agenda.timezone');
        $jours = $vue === 'jour' ? 1 : 7;
        $debut = $vue === 'jour' ? $date->startOfDay() : $date->startOfWeek(CarbonImmutable::MONDAY);
        $fin = $debut->addDays($jours);
        $cliniques = $praticien->cliniques()->orderBy('nom')->get();
        $iso = fn (CarbonImmutable $moment) => $moment->setTimezone($timezone)->toIso8601String();

        return [
            'vue' => $vue,
            'debut' => $debut->toDateString(),
            'fin' => $fin->toDateString(),
            ...$this->navigation($debut, $jours),
            'cliniques' => $cliniques->map(fn (Clinique $clinique) => $clinique->only(['id', 'nom', 'couleur', 'active']))->values(),
            'creneaux' => $this->slots->slots(collect([$praticien]), $debut, $fin)
                ->map(fn (Slot $slot) => [
                    'debut' => $iso($slot->start),
                    'fin' => $iso($slot->end),
                    'cliniqueId' => $slot->cliniqueId,
                ])
                ->values(),
            'absences' => $praticien->absences()
                ->where('debut', '<', $fin->utc())
                ->where('fin', '>', $debut->utc())
                ->orderBy('debut')
                ->get()
                ->map(fn (Absence $absence) => [
                    'debut' => $iso($absence->debut),
                    'fin' => $iso($absence->fin),
                    'cliniqueId' => $absence->clinique_id,
                ])
                ->values(),
            'fermetures' => Fermeture::query()
                ->whereIn('clinique_id', $cliniques->modelKeys())
                ->whereBetween('date', [$debut->toDateString(), $fin->subDay()->toDateString()])
                ->orderBy('date')
                ->get()
                ->map(fn (Fermeture $fermeture) => [
                    'date' => $fermeture->date->toDateString(),
                    'cliniqueId' => $fermeture->clinique_id,
                    'libelle' => $fermeture->libelle,
                ])
                ->values(),
        ];
    }

    /** @return array{precedent: string|null, suivant: string|null} */
    private function navigation(CarbonImmutable $debut, int $jours): array
    {
        [$min, $max] = AgendaRequest::bounds();
        $precedent = $debut->subDays($jours);
        $suivant = $debut->addDays($jours);

        return [
            // La période précédente reste consultable tant qu'un de ses jours est dans la fenêtre.
            'precedent' => $precedent->addDays($jours - 1)->lessThan($min) ? null : $precedent->max($min)->toDateString(),
            'suivant' => $suivant->greaterThan($max) ? null : $suivant->toDateString(),
        ];
    }
}

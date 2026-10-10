<?php

namespace App\RendezVous;

use App\Agenda\Slot;
use App\Agenda\SlotCalculator;
use App\Enums\UserStatus;
use App\Http\Requests\RendezVous\CreneauxRequest;
use App\Models\Clinique;
use App\Models\Praticien;
use App\Models\Specialite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Créneaux libres d'une semaine, filtrés par spécialité, clinique et praticien (PAT-04). Partagé par
 * le patient, le praticien qui déplace un rendez-vous et le standard (ADM-07).
 */
class RechercheCreneaux
{
    public function __construct(
        private readonly SlotCalculator $slots,
        private readonly BookingRules $rules,
    ) {}

    /** @return array<string, mixed> */
    public function semaine(
        CarbonImmutable $jour,
        ?int $specialite = null,
        ?int $clinique = null,
        ?int $praticien = null,
        bool $delaiMinimum = true,
    ): array {
        $timezone = (string) config('medlink.agenda.timezone');
        $jour = $jour->setTimezone($timezone)->startOfDay();
        $fin = $jour->addDays(CreneauxRequest::JOURS);
        $now = CarbonImmutable::now($timezone);

        $praticiens = $this->praticiensActifs();
        $cliniques = Clinique::query()->where('active', true)->orderBy('nom')->get()->keyBy('id');
        $retenus = $praticiens
            ->when($specialite !== null, fn ($liste) => $liste->where('specialite_id', $specialite))
            ->when($praticien !== null, fn ($liste) => $liste->where('id', $praticien));
        $filtreClinique = $clinique === null ? null : $cliniques->get($clinique);

        $creneaux = $clinique !== null && $filtreClinique === null
            ? collect()
            : $this->slots->slots($retenus->toBase(), $jour, $fin, $filtreClinique)
                ->filter(fn (Slot $slot) => ! $delaiMinimum || $this->rules->delaiMinimumRespecte($slot->start, $now));

        $parId = $praticiens->keyBy('id');
        $iso = fn (CarbonImmutable $moment) => $moment->setTimezone($timezone)->toIso8601String();

        [$min, $max] = CreneauxRequest::bounds();

        return [
            'filtres' => [
                'date' => $jour->toDateString(),
                'specialite' => $specialite,
                'clinique' => $clinique,
                'praticien' => $praticien,
            ],
            'options' => [
                'specialites' => Specialite::query()->where('active', true)->orderBy('libelle')->get(['id', 'libelle']),
                'cliniques' => $cliniques->values()->map(fn (Clinique $c) => $c->only(['id', 'nom', 'couleur'])),
                'praticiens' => $praticiens->map(fn (Praticien $p) => [
                    'id' => $p->id,
                    'nom' => $p->user->name,
                    'specialiteId' => $p->specialite_id,
                    'cliniqueIds' => $p->cliniques->pluck('id')->intersect($cliniques->keys())->values(),
                ])->values(),
            ],
            'jours' => collect(range(0, CreneauxRequest::JOURS - 1))->map(function (int $decalage) use ($jour, $creneaux, $parId, $cliniques, $iso, $timezone) {
                $date = $jour->addDays($decalage)->toDateString();

                return [
                    'date' => $date,
                    'creneaux' => $creneaux
                        ->filter(fn (Slot $slot) => $slot->start->setTimezone($timezone)->toDateString() === $date)
                        ->map(function (Slot $slot) use ($parId, $cliniques, $iso) {
                            /** @var Praticien $fiche */
                            $fiche = $parId->get($slot->praticienId);
                            /** @var Clinique $lieu */
                            $lieu = $cliniques->get($slot->cliniqueId);

                            return [
                                'debut' => $iso($slot->start),
                                'fin' => $iso($slot->end),
                                'praticienId' => $fiche->id,
                                'praticienNom' => $fiche->user->name,
                                'specialite' => $fiche->specialite->libelle,
                                'cliniqueId' => $lieu->id,
                                'cliniqueNom' => $lieu->nom,
                                'couleur' => $lieu->couleur,
                            ];
                        })
                        ->values(),
                ];
            }),
            // Bornes du sélecteur de date : une date hors fenêtre est refusée par le serveur (422).
            'bornes' => ['min' => $min->toDateString(), 'max' => $max->toDateString()],
            'precedent' => $jour->lessThanOrEqualTo($min) ? null : $jour->subDays(CreneauxRequest::JOURS)->max($min)->toDateString(),
            'suivant' => $jour->addDays(CreneauxRequest::JOURS)->greaterThan($max) ? null : $jour->addDays(CreneauxRequest::JOURS)->toDateString(),
        ];
    }

    /** @return Collection<int, Praticien> Praticiens réservables : compte actif, spécialité active, au moins une clinique active. */
    private function praticiensActifs(): Collection
    {
        return Praticien::query()
            ->whereHas('user', fn (Builder $q) => $q->where('status', UserStatus::Active->value))
            ->whereHas('specialite', fn (Builder $q) => $q->where('active', true))
            ->whereHas('cliniques', fn (Builder $q) => $q->where('active', true))
            ->with(['user', 'specialite', 'cliniques'])
            ->get()
            ->sortBy(fn (Praticien $p) => $p->user->name)
            ->values();
    }
}

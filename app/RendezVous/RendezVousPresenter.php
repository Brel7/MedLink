<?php

namespace App\RendezVous;

use App\Enums\Role;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;

/** Rendez-vous tel qu'affiché au patient (PAT-07) : instants en heure de Tunis, motif compris. */
class RendezVousPresenter
{
    public function __construct(private readonly BookingRules $rules) {}

    /** @return array<string, mixed> */
    public function pourPatient(RendezVous $rdv, CarbonImmutable $now): array
    {
        $timezone = (string) config('medlink.agenda.timezone');

        return [
            'id' => $rdv->id,
            'debut' => $rdv->debut->setTimezone($timezone)->toIso8601String(),
            'fin' => $rdv->fin->setTimezone($timezone)->toIso8601String(),
            'statut' => $rdv->statut->value,
            'annulePar' => $rdv->annule_par?->value,
            'clinique' => $rdv->clinique->only(['nom', 'couleur', 'adresse']),
            'praticienNom' => $rdv->praticien->user->name,
            'specialite' => $rdv->praticien->specialite->libelle,
            'motif' => $rdv->motif,
            'modifiable' => $this->rules->modifiablePar($rdv, Role::Patient, $now),
        ];
    }
}

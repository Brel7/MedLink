<?php

namespace App\RendezVous;

use App\Enums\Role;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;

/** Rendez-vous tel qu'affiché au patient (PAT-07) ou au standard (ADM-07) : instants en heure de Tunis. */
class RendezVousPresenter
{
    public function __construct(private readonly BookingRules $rules) {}

    /** @return array<string, mixed> Le motif compris : c'est le sien. */
    public function pourPatient(RendezVous $rdv, CarbonImmutable $now): array
    {
        return [...$this->commun($rdv), 'motif' => $rdv->motif, 'modifiable' => $this->rules->modifiablePar($rdv, Role::Patient, $now)];
    }

    /** @return array<string, mixed> Sans le motif, qui ne quitte jamais le serveur pour le standard. */
    public function pourStandard(RendezVous $rdv, CarbonImmutable $now): array
    {
        return [...$this->commun($rdv), 'modifiable' => $this->rules->modifiablePar($rdv, Role::Administratif, $now)];
    }

    /** @return array<string, mixed> */
    private function commun(RendezVous $rdv): array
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
        ];
    }
}

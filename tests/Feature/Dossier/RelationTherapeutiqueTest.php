<?php

use App\Dossier\RelationTherapeutique;
use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RendezVous;

/** PRA-04 : relation thérapeutique = au moins un rendez-vous confirmé ou non honoré avec ce praticien. */
beforeEach(function () {
    $this->praticien = Praticien::factory()->create();
    $this->patient = Patient::factory()->create();
    $this->relation = app(RelationTherapeutique::class);
});

it('opens the relation for some statuses only', function (StatutRendezVous $statut, bool $passe, bool $attendu) {
    $debut = $passe ? now()->subWeek() : now()->addWeek();
    RendezVous::factory()->create([
        'patient_id' => $this->patient->id, 'praticien_id' => $this->praticien->id,
        'debut' => $debut, 'fin' => $debut->copy()->addMinutes(20),
        'statut' => $statut,
        ...($statut === StatutRendezVous::Annule ? ['annule_par' => Role::Patient, 'annule_le' => now()] : []),
    ]);

    expect($this->relation->existe($this->praticien, $this->patient))->toBe($attendu);
})->with([
    'confirmé à venir' => [StatutRendezVous::Confirme, false, true],
    'confirmé passé' => [StatutRendezVous::Confirme, true, true],
    'non honoré' => [StatutRendezVous::NonHonore, true, true],
    'annulé seulement' => [StatutRendezVous::Annule, false, false],
]);

it('has no relation without any appointment, or with another practitioner', function () {
    RendezVous::factory()->create(['patient_id' => $this->patient->id]);

    expect($this->relation->existe($this->praticien, $this->patient))->toBeFalse();
});

it('lists the practitioner patients once each', function () {
    $autre = Patient::factory()->create();
    $annule = Patient::factory()->create();
    foreach ([7, 14] as $jours) {
        RendezVous::factory()->create([
            'patient_id' => $this->patient->id, 'praticien_id' => $this->praticien->id,
            'debut' => now()->addDays($jours), 'fin' => now()->addDays($jours)->addMinutes(20),
        ]);
    }
    RendezVous::factory()->create(['patient_id' => $autre->id]);
    RendezVous::factory()->create([
        'patient_id' => $annule->id, 'praticien_id' => $this->praticien->id,
        'statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now(),
    ]);

    expect($this->relation->patientsDe($this->praticien)->pluck('id')->all())->toBe([$this->patient->id]);
});

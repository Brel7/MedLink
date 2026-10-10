<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\RendezVous;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/** PRA-04 : le praticien n'ouvre que le dossier de ses patients ; tout refus est journalisé (SEC-06). */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->fiche = $this->medecin->praticien;
    $this->patient = Patient::factory()->create(['first_name' => 'Amel', 'last_name' => 'Trabelsi', 'record_number' => 'ML-000201']);
    $this->rdv = fn (Patient $patient, array $attributs = []) => RendezVous::factory()->create([
        'patient_id' => $patient->id, 'praticien_id' => $this->fiche->id, ...$attributs,
    ]);
});

it('lists only the practitioner patients', function () {
    ($this->rdv)($this->patient);
    $absent = Patient::factory()->create();
    ($this->rdv)($absent, ['debut' => now()->subWeek(), 'fin' => now()->subWeek()->addMinutes(20), 'statut' => StatutRendezVous::NonHonore]);
    $annule = Patient::factory()->create();
    ($this->rdv)($annule, ['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now()]);
    $confrere = Patient::factory()->create();
    RendezVous::factory()->create(['patient_id' => $confrere->id]);

    $this->actingAs($this->medecin)
        ->get(route('praticien.patients.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('praticien/patients/index')
            ->where('patients', fn ($liste) => collect($liste)->pluck('id')->sort()->values()->all()
                === collect([$this->patient->id, $absent->id])->sort()->values()->all()));
});

it('opens the record of a patient in care and logs it', function () {
    ($this->rdv)($this->patient);

    $this->actingAs($this->medecin)
        ->get(route('praticien.patients.show', $this->patient))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('praticien/patients/show')
            ->where('patient.nom', 'Amel Trabelsi')
            ->where('patient.dossier', 'ML-000201')
            ->has('rendezVous', 1)
            ->has('comptesRendus', 0)
            ->has('documents', 0));

    $trace = AuditLog::where('action', 'dossier.viewed')->sole();
    expect((int) $trace->subject_id)->toBe($this->patient->id)
        ->and($trace->context['praticien_id'])->toBe($this->fiche->id);
});

it('refuses and logs the record of a patient without relation', function (bool $avecAnnulation) {
    if ($avecAnnulation) {
        ($this->rdv)($this->patient, ['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now()]);
    }

    $this->actingAs($this->medecin)
        ->get(route('praticien.patients.show', $this->patient))
        ->assertForbidden();

    expect(AuditLog::where('action', 'access.denied')->count())->toBe(1)
        ->and(AuditLog::where('action', 'dossier.viewed')->exists())->toBeFalse();
})->with([
    'aucun rendez-vous' => [false],
    'rendez-vous annulé seulement' => [true],
]);

it('refuses the record to front desk, DSI and patients', function (Role $role) {
    ($this->rdv)($this->patient);

    $this->actingAs(userWithRole($role))
        ->get(route('praticien.patients.show', $this->patient))
        ->assertForbidden();
})->with([Role::Administratif, Role::Dsi, Role::Patient]);

it('links the appointment detail to the record', function () {
    $rdv = ($this->rdv)($this->patient);

    $this->actingAs($this->medecin)
        ->get(route('praticien.rendez-vous.show', $rdv))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dossierUrl', route('praticien.patients.show', $this->patient, false)));
});

// Démonstration du sous-projet 5 : un praticien qui vient de recevoir son rôle n'a pas encore de fiche.
it('explains a missing practitioner record instead of answering 403', function () {
    $sansFiche = userWithRole(Role::Praticien);

    $this->actingAs($sansFiche)->get(route('praticien.patients.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('praticien/patients/index')
            ->where('fiche', false)
            ->has('patients', 0));
});

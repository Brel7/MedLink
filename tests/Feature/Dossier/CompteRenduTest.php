<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\AuditLog;
use App\Models\CompteRendu;
use App\Models\Patient;
use App\Models\RendezVous;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

/** PRA-05, RG-10 : comptes-rendus chiffrés, versionnés ; lus par les praticiens du patient, modifiés par l'auteur. */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->confrere = praticienWithFiche(['Tunis'], 'Cardiologie');
    $this->patient = Patient::factory()->create();
    $this->rdv = RendezVous::factory()->create(['patient_id' => $this->patient->id, 'praticien_id' => $this->medecin->praticien->id]);
    RendezVous::factory()->create([
        'patient_id' => $this->patient->id, 'praticien_id' => $this->confrere->praticien->id,
        'debut' => now()->addWeeks(2), 'fin' => now()->addWeeks(2)->addMinutes(20),
    ]);
    $this->ecrire = fn (array $donnees = []) => $this->actingAs($this->medecin)
        ->post(route('praticien.comptes-rendus.store', $this->patient), ['contenu' => 'Toux sèche depuis dix jours.', ...$donnees]);
});

it('writes a report as version 1 and logs it without content', function () {
    ($this->ecrire)(['rendez_vous_id' => $this->rdv->id])->assertSessionHasNoErrors()->assertRedirect();

    $compteRendu = CompteRendu::sole();
    expect($compteRendu->praticien_id)->toBe($this->medecin->praticien->id)
        ->and($compteRendu->rendez_vous_id)->toBe($this->rdv->id)
        ->and($compteRendu->derniereVersion->numero)->toBe(1)
        ->and($compteRendu->derniereVersion->contenu)->toBe('Toux sèche depuis dix jours.');

    $trace = AuditLog::where('action', 'compte_rendu.created')->sole();
    expect($trace->context)->toHaveKeys(['patient_id', 'compte_rendu_id', 'numero'])
        ->and(json_encode($trace->context))->not->toContain('Toux');
});

it('adds a version on each change and keeps the previous ones', function () {
    ($this->ecrire)();
    $compteRendu = CompteRendu::sole();

    $this->actingAs($this->medecin)
        ->post(route('praticien.comptes-rendus.update', $compteRendu), ['contenu' => 'Toux sèche, fièvre à 38,5.'])
        ->assertSessionHasNoErrors();

    expect($compteRendu->versions()->pluck('contenu')->all())->toBe(['Toux sèche depuis dix jours.', 'Toux sèche, fièvre à 38,5.'])
        ->and(AuditLog::where('action', 'compte_rendu.versioned')->sole()->context['numero'])->toBe(2);
});

it('shows the latest version to every practitioner in care, versions to the author only', function () {
    ($this->ecrire)();
    $compteRendu = CompteRendu::sole();
    $this->actingAs($this->medecin)->post(route('praticien.comptes-rendus.update', $compteRendu), ['contenu' => 'Version 2.']);

    $this->actingAs($this->confrere)
        ->get(route('praticien.comptes-rendus.show', $compteRendu))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('praticien/comptes-rendus/show')
            ->where('compteRendu.contenu', 'Version 2.')
            ->where('compteRendu.modifiable', false)
            ->where('versions', null));

    $this->actingAs($this->medecin)
        ->get(route('praticien.comptes-rendus.show', $compteRendu))
        ->assertInertia(fn (Assert $page) => $page
            ->where('compteRendu.modifiable', true)
            ->has('versions', 2));

    expect(AuditLog::where('action', 'compte_rendu.viewed')->count())->toBe(2)
        ->and(AuditLog::where('action', 'compte_rendu.versions_viewed')->count())->toBe(1);
});

it('refuses a change by another practitioner', function () {
    ($this->ecrire)();

    $this->actingAs($this->confrere)
        ->post(route('praticien.comptes-rendus.update', CompteRendu::sole()), ['contenu' => 'Falsifié'])
        ->assertForbidden();

    expect(CompteRendu::sole()->versions()->count())->toBe(1);
});

it('rejects forged fields', function (array $donnees) {
    ($this->ecrire)($donnees)->assertSessionHasErrors();

    expect(CompteRendu::count())->toBe(0);
})->with([
    'contenu en tableau' => fn () => ['contenu' => ['a', 'b']],
    'contenu vide' => fn () => ['contenu' => ''],
    'contenu trop long' => fn () => ['contenu' => str_repeat('a', 20001)],
    'rendez-vous d’un autre praticien' => fn () => ['rendez_vous_id' => RendezVous::where('praticien_id', $this->confrere->praticien->id)->value('id')],
    'rendez-vous d’un autre patient' => fn () => ['rendez_vous_id' => RendezVous::factory()->create(['praticien_id' => $this->medecin->praticien->id, 'debut' => now()->addDays(3), 'fin' => now()->addDays(3)->addMinutes(20)])->id],
]);

it('closes the record when the relation ends, but keeps the report for colleagues', function () {
    ($this->ecrire)();
    $compteRendu = CompteRendu::sole();
    $this->rdv->update(['statut' => StatutRendezVous::Annule, 'annule_par' => Role::Patient, 'annule_le' => now()]);

    $this->actingAs($this->medecin)->get(route('praticien.patients.show', $this->patient))->assertForbidden();
    $this->actingAs($this->medecin)->get(route('praticien.comptes-rendus.show', $compteRendu))->assertForbidden();
    $this->actingAs($this->confrere)->get(route('praticien.comptes-rendus.show', $compteRendu))->assertOk();
});

it('throttles report writes to 20 per minute', function () {
    foreach (range(1, 20) as $essai) {
        ($this->ecrire)(['contenu' => ''])->assertRedirect();
    }

    ($this->ecrire)(['contenu' => ''])->assertTooManyRequests();
});

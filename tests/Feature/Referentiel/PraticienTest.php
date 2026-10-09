<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Specialite;
use Database\Seeders\ReferentielSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ReferentielSeeder::class]);
    $this->admin = userWithRole(Role::Administratif);
    $this->cliniques = Clinique::pluck('id', 'nom');
    $this->generale = Specialite::where('libelle', 'Médecine générale')->sole();
});

it('lists practitioner accounts and flags those without a record', function () {
    $avecFiche = praticienWithFiche(['Tunis']);
    $sansFiche = userWithRole(Role::Praticien, ['name' => 'Dr Sans Fiche']);
    userWithRole(Role::Patient);

    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.praticiens.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/referentiel/praticiens/index')
            ->has('praticiens', 2)
            ->where('praticiens', fn ($praticiens) => collect($praticiens)->firstWhere('userId', $sansFiche->id)['aCompleter'] === true
                && collect($praticiens)->firstWhere('userId', $avecFiche->id)['cliniques'] === ['Tunis']));
});

it('filters the list by clinic', function () {
    praticienWithFiche(['Tunis']);
    $sousse = praticienWithFiche(['Sousse']);

    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.praticiens.index', ['clinique' => $this->cliniques['Sousse']]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('praticiens', 1)
            ->where('praticiens.0.userId', $sousse->id));
});

it('creates a record for a practitioner account with audit', function () {
    $user = userWithRole(Role::Praticien);

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.praticiens.update', $user), [
            'specialite_id' => $this->generale->id,
            'cliniques' => [$this->cliniques['Tunis'], $this->cliniques['Sfax']],
        ])
        ->assertRedirect(route('administratif.referentiel.praticiens.edit', $user));

    $fiche = $user->fresh()->praticien;
    expect($fiche->cliniques->pluck('nom')->sort()->values()->all())->toBe(['Sfax', 'Tunis'])
        ->and(AuditLog::where('action', 'referentiel.praticien.created')->sole()->context['cliniques'])
        ->toBe(collect([$this->cliniques['Tunis'], $this->cliniques['Sfax']])->sort()->values()->all());
});

it('updates specialty and clinics with audit', function () {
    $user = praticienWithFiche(['Tunis']);
    $cardio = Specialite::where('libelle', 'Cardiologie')->sole();

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.praticiens.update', $user), [
            'specialite_id' => $cardio->id,
            'cliniques' => [$this->cliniques['Sousse'], $this->cliniques['Tunis']],
        ])
        ->assertSessionHasNoErrors();

    $changes = AuditLog::where('action', 'referentiel.praticien.updated')->sole()->context['changes'];
    expect($changes['cliniques'])->toBe([
        [$this->cliniques['Tunis']],
        collect([$this->cliniques['Tunis'], $this->cliniques['Sousse']])->sort()->values()->all(),
    ])->and($changes['specialite_id'])->toBe([$this->generale->id, $cardio->id]);
});

it('shows the edit form with current values', function () {
    $user = praticienWithFiche(['Tunis']);

    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.praticiens.edit', $user))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/referentiel/praticiens/edit')
            ->where('praticien.specialiteId', $this->generale->id)
            ->where('praticien.cliniques', [$this->cliniques['Tunis']])
            ->has('specialites', 3)
            ->has('cliniques', 3));
});

it('returns 404 for a user who is not a practitioner', function () {
    $patient = userWithRole(Role::Patient);

    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.praticiens.edit', $patient))
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.praticiens.update', $patient), [
            'specialite_id' => $this->generale->id,
            'cliniques' => [$this->cliniques['Tunis']],
        ])
        ->assertNotFound();

    expect($patient->fresh()->praticien)->toBeNull();
});

it('validates practitioner input', function (array $payload, string $field) {
    $user = userWithRole(Role::Praticien);

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.praticiens.update', $user), [
            'specialite_id' => $this->generale->id,
            'cliniques' => [$this->cliniques['Tunis']],
            ...$payload,
        ])
        ->assertSessionHasErrors($field);
})->with([
    'aucune clinique' => [['cliniques' => []], 'cliniques'],
    'clinique inconnue' => [['cliniques' => [999999]], 'cliniques.0'],
    'spécialité inconnue' => [['specialite_id' => 999999], 'specialite_id'],
]);

it('refuses an inactive specialty', function () {
    $this->generale->update(['active' => false]);

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.praticiens.update', userWithRole(Role::Praticien)), [
            'specialite_id' => $this->generale->id,
            'cliniques' => [$this->cliniques['Tunis']],
        ])
        ->assertSessionHasErrors('specialite_id');
});

it('refuses to detach a clinic that still has availability', function () {
    $user = praticienWithFiche(['Tunis', 'Sousse']);
    Disponibilite::factory()->create([
        'praticien_id' => $user->praticien->id,
        'clinique_id' => $this->cliniques['Sousse'],
    ]);

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.praticiens.update', $user), [
            'specialite_id' => $this->generale->id,
            'cliniques' => [$this->cliniques['Tunis']],
        ])
        ->assertSessionHasErrors(['cliniques' => 'Supprimez d’abord les plages de ce praticien à Sousse.']);

    expect($user->praticien->cliniques()->pluck('nom')->sort()->values()->all())->toBe(['Sousse', 'Tunis'])
        ->and(AuditLog::where('action', 'referentiel.praticien.updated')->count())->toBe(0);
});

it('forbids practitioner record writes to practitioners', function () {
    $user = praticienWithFiche(['Tunis']);

    $this->actingAs($user)
        ->put(route('administratif.referentiel.praticiens.update', $user), [
            'specialite_id' => $this->generale->id,
            'cliniques' => [$this->cliniques['Tunis'], $this->cliniques['Sfax']],
        ])
        ->assertForbidden();

    expect($user->praticien->cliniques()->count())->toBe(1);
});

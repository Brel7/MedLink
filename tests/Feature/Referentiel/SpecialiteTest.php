<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Specialite;
use Database\Seeders\ReferentielSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ReferentielSeeder::class]);
    $this->admin = userWithRole(Role::Administratif);
});

it('lists specialties', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.specialites.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/referentiel/specialites/index')
            ->has('specialites', 3));
});

it('creates a specialty with audit', function () {
    $this->actingAs($this->admin)
        ->post(route('administratif.referentiel.specialites.store'), [
            'libelle' => 'Dermatologie',
            'duree_minutes' => 15,
            'active' => true,
        ])
        ->assertRedirect(route('administratif.referentiel.specialites.index'));

    $specialite = Specialite::where('libelle', 'Dermatologie')->sole();
    expect($specialite->duree_minutes)->toBe(15)
        ->and(AuditLog::where('action', 'referentiel.specialite.created')->sole()->subject_id)->toBe((string) $specialite->id);
});

it('updates duration and active flag with audit', function () {
    $generale = Specialite::where('libelle', 'Médecine générale')->sole();

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.specialites.update', $generale), [
            'libelle' => 'Médecine générale',
            'duree_minutes' => 25,
            'active' => false,
        ])
        ->assertRedirect(route('administratif.referentiel.specialites.index'));

    $changes = AuditLog::where('action', 'referentiel.specialite.updated')->sole()->context['changes'];
    expect($changes['duree_minutes'])->toBe([20, 25])
        ->and($changes['active'])->toBe([true, false])
        ->and($generale->fresh()->active)->toBeFalse();
});

it('validates specialty input', function (array $payload, string $field) {
    $this->actingAs($this->admin)
        ->post(route('administratif.referentiel.specialites.store'), [
            'libelle' => 'Nouvelle',
            'duree_minutes' => 20,
            ...$payload,
        ])
        ->assertSessionHasErrors($field);
})->with([
    'durée trop courte' => [['duree_minutes' => 7], 'duree_minutes'],
    'durée trop longue' => [['duree_minutes' => 125], 'duree_minutes'],
    'pas de 5 minutes' => [['duree_minutes' => 22], 'duree_minutes'],
    'libellé en double' => [['libelle' => 'Cardiologie'], 'libelle'],
    'libellé vide' => [['libelle' => ''], 'libelle'],
]);

it('keeps its own label when updating', function () {
    $cardio = Specialite::where('libelle', 'Cardiologie')->sole();

    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.specialites.update', $cardio), [
            'libelle' => 'Cardiologie',
            'duree_minutes' => 30,
            'active' => true,
        ])
        ->assertSessionHasNoErrors();

    expect(AuditLog::where('action', 'referentiel.specialite.updated')->count())->toBe(0);
});

it('forbids specialty writes to practitioners', function () {
    $this->actingAs(userWithRole(Role::Praticien))
        ->post(route('administratif.referentiel.specialites.store'), ['libelle' => 'X', 'duree_minutes' => 20])
        ->assertForbidden();

    expect(Specialite::where('libelle', 'X')->exists())->toBeFalse();
});

it('deactivates a specialty when the unchecked box is left out of the form', function () {
    $generale = Specialite::where('libelle', 'Médecine générale')->sole();

    // Une case à cocher décochée n'est pas envoyée par le navigateur.
    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.specialites.update', $generale), [
            'libelle' => 'Médecine générale',
            'duree_minutes' => 20,
        ])
        ->assertRedirect(route('administratif.referentiel.specialites.index'));

    expect($generale->fresh()->active)->toBeFalse();
});

it('rejects an array label without a server error', function () {
    $this->actingAs($this->admin)
        ->post(route('administratif.referentiel.specialites.store'), [
            'libelle' => ['Dermatologie'],
            'duree_minutes' => 15,
        ])
        ->assertSessionHasErrors('libelle');
});

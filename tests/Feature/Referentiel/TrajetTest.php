<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Trajet;
use Database\Seeders\ReferentielSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ReferentielSeeder::class]);
    $this->admin = userWithRole(Role::Administratif);
    $tunis = Clinique::where('nom', 'Tunis')->value('id');
    $sfax = Clinique::where('nom', 'Sfax')->value('id');
    $this->trajet = Trajet::where('clinique_a_id', min($tunis, $sfax))->where('clinique_b_id', max($tunis, $sfax))->sole();
});

it('lists travel times on the clinics page', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.cliniques.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('trajets', 3)
            ->where('trajets', fn ($trajets) => collect($trajets)->contains(
                fn ($t) => $t['libelle'] === 'Sfax – Tunis' && $t['dureeMinutes'] === 210,
            )));
});

it('updates a travel time with audit', function () {
    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.trajets.update', $this->trajet), ['duree_minutes' => 240])
        ->assertRedirect(route('administratif.referentiel.cliniques.index'));

    expect($this->trajet->fresh()->duree_minutes)->toBe(240)
        ->and(AuditLog::where('action', 'referentiel.trajet.updated')->sole()->context['changes']['duree_minutes'])->toBe([210, 240]);
});

it('validates travel time input', function (mixed $duree) {
    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.trajets.update', $this->trajet), ['duree_minutes' => $duree])
        ->assertSessionHasErrors('duree_minutes');

    expect($this->trajet->fresh()->duree_minutes)->toBe(210);
})->with([45, 605, 182, 'trois heures']);

it('forbids travel time writes to practitioners', function () {
    $this->actingAs(userWithRole(Role::Praticien))
        ->put(route('administratif.referentiel.trajets.update', $this->trajet), ['duree_minutes' => 60])
        ->assertForbidden();

    expect($this->trajet->fresh()->duree_minutes)->toBe(210);
});

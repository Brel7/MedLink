<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Clinique;
use App\Models\Fermeture;
use Database\Seeders\ReferentielSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function () {
    Carbon::setTestNow('2026-10-09 12:00');
    $this->seed([RoleSeeder::class, ReferentielSeeder::class]);
    $this->admin = userWithRole(Role::Administratif);
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
});

function cliniquePayload(array $overrides = []): array
{
    return [
        'nom' => 'Tunis',
        'ville' => 'Tunis',
        'adresse' => '12, avenue de la Liberté, Tunis',
        'couleur' => '#1F6F8B',
        'active' => true,
        ...$overrides,
    ];
}

it('lists clinics for administratif staff', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.cliniques.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/referentiel/cliniques/index')
            ->has('cliniques', 3));
});

it('shows a clinic with its closures', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.referentiel.cliniques.edit', $this->tunis))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/referentiel/cliniques/edit')
            ->where('clinique.nom', 'Tunis')
            ->has('fermetures', 4));
});

it('updates a clinic and audits the changes', function () {
    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.cliniques.update', $this->tunis), cliniquePayload([
            'adresse' => '1, rue de Marseille, Tunis',
            'couleur' => '#123ABC',
            'active' => false,
        ]))
        ->assertRedirect(route('administratif.referentiel.cliniques.edit', $this->tunis));

    expect($this->tunis->fresh())
        ->couleur->toBe('#123ABC')
        ->active->toBeFalse();

    $log = AuditLog::where('action', 'referentiel.clinique.updated')->sole();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->context['changes']['couleur'])->toBe(['#1F6F8B', '#123ABC'])
        ->and($log->context['changes']['active'])->toBe([true, false])
        ->and($log->context['changes'])->not->toHaveKey('nom');
});

it('validates clinic input', function (array $overrides, string $field) {
    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.cliniques.update', $this->tunis), cliniquePayload($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'couleur invalide' => [['couleur' => 'red'], 'couleur'],
    'nom trop long' => [['nom' => str_repeat('a', 121)], 'nom'],
    'nom vide' => [['nom' => ''], 'nom'],
]);

it('adds and removes a future closure with audit', function () {
    $this->actingAs($this->admin)
        ->post(route('administratif.referentiel.fermetures.store', $this->tunis), [
            'date' => '2026-11-07',
            'libelle' => 'Fermeture exceptionnelle',
        ])
        ->assertRedirect();

    $fermeture = Fermeture::where('clinique_id', $this->tunis->id)->whereDate('date', '2026-11-07')->sole();
    expect(AuditLog::where('action', 'referentiel.fermeture.created')->count())->toBe(1);

    $this->actingAs($this->admin)
        ->delete(route('administratif.referentiel.fermetures.destroy', $fermeture))
        ->assertRedirect();

    expect(Fermeture::find($fermeture->id))->toBeNull()
        ->and(AuditLog::where('action', 'referentiel.fermeture.deleted')->count())->toBe(1);
});

it('refuses a duplicate closure date for the same clinic', function () {
    $this->actingAs($this->admin)
        ->post(route('administratif.referentiel.fermetures.store', $this->tunis), [
            'date' => '2026-10-15',
            'libelle' => 'Doublon',
        ])
        ->assertSessionHasErrors('date');
});

it('refuses a past closure and deleting a past closure', function () {
    $this->actingAs($this->admin)
        ->post(route('administratif.referentiel.fermetures.store', $this->tunis), [
            'date' => '2026-10-08',
            'libelle' => 'Hier',
        ])
        ->assertSessionHasErrors('date');

    $passee = Fermeture::create(['clinique_id' => $this->tunis->id, 'date' => '2026-10-01', 'libelle' => 'Passée']);

    $this->actingAs($this->admin)
        ->delete(route('administratif.referentiel.fermetures.destroy', $passee))
        ->assertForbidden();

    expect(Fermeture::find($passee->id))->not->toBeNull();
});

it('forbids referentiel writes to other roles', function (Role $role) {
    $user = userWithRole($role);

    $this->actingAs($user)
        ->put(route('administratif.referentiel.cliniques.update', $this->tunis), cliniquePayload(['couleur' => '#000000']))
        ->assertForbidden();

    expect($this->tunis->fresh()->couleur)->toBe('#1F6F8B')
        ->and(AuditLog::where('action', 'access.denied')->where('user_id', $user->id)->count())->toBe(1);
})->with([Role::Praticien, Role::Patient, Role::Dsi]);

it('forbids referentiel writes to staff without the permission', function () {
    $sansPermission = userWithRole(Role::Administratif);
    $sansPermission->roles->first()->revokePermissionTo('referentiel.manage');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($sansPermission->fresh())
        ->get(route('administratif.referentiel.cliniques.index'))
        ->assertForbidden();
});

it('rejects an array colour without a server error', function () {
    $this->actingAs($this->admin)
        ->put(route('administratif.referentiel.cliniques.update', $this->tunis), cliniquePayload(['couleur' => ['#1F6F8B']]))
        ->assertSessionHasErrors('couleur');
});

<?php

use App\Enums\Role;
use App\Models\RendezVous;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 07:00', 'Africa/Tunis'));
    $this->seed(DatabaseSeeder::class);
    $this->admin = User::where('email', 'admin.sousse@demo.medlink.tn')->sole();
    $this->haddad = User::where('email', 'dr.haddad@demo.medlink.tn')->sole();
});

it('shows any practitioner agenda read-only', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show', ['praticien' => $this->haddad->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administratif/agendas/show')
            ->has('praticiens', 3)
            ->where('selection', $this->haddad->id)
            ->where('agenda.vue', 'semaine')
            ->has('agenda.cliniques', 2)
            ->where('agenda.creneaux', fn ($creneaux) => count($creneaux) > 0));
});

it('keeps the selected practitioner in navigation-friendly props', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show', ['praticien' => $this->haddad->id, 'vue' => 'jour', 'date' => '2026-10-13']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.vue', 'jour')
            ->where('agenda.debut', '2026-10-13'));
});

it('returns 404 for an unknown or non-practitioner id', function () {
    $patient = User::where('email', 'patient@demo.medlink.tn')->sole();

    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show', ['praticien' => 999999]))
        ->assertNotFound();
    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show', ['praticien' => $patient->id]))
        ->assertNotFound();
    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show', ['praticien' => 'abc']))
        ->assertNotFound();
});

it('defaults to the first practitioner when none is selected', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('praticiens.0.nom', 'Dr Anis Toumi')
            ->where('selection', User::where('email', 'praticien.sans-mfa@demo.medlink.tn')->value('id')));
});

it('rejects out-of-range periods with 422', function () {
    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show', ['praticien' => $this->haddad->id, 'date' => '2027-06-01']))
        ->assertStatus(422);
});

it('is forbidden to practitioners and patients', function (Role $role) {
    $this->actingAs(userWithRole($role))
        ->get(route('administratif.agendas.show'))
        ->assertForbidden();
})->with([Role::Praticien, Role::Patient, Role::Dsi]);

it('shows booked appointments to the front desk without the reason', function () {
    $fiche = $this->haddad->praticien;
    $debut = CarbonImmutable::parse('2026-10-13 09:00', 'Africa/Tunis');
    $rdv = RendezVous::factory()->create([
        'praticien_id' => $fiche->id,
        'clinique_id' => $fiche->cliniques()->value('cliniques.id'),
        'debut' => $debut, 'fin' => $debut->addMinutes(30), 'motif' => 'Palpitations',
    ]);

    // Les rendez-vous de démonstration du seeder peuvent aussi figurer dans la semaine.
    $this->actingAs($this->admin)
        ->get(route('administratif.agendas.show', ['praticien' => $this->haddad->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.rendezVous', fn ($liste) => collect($liste)->contains('id', $rdv->id)
                && collect($liste)->every(fn ($r) => isset($r['patientNom']) && ! array_key_exists('motif', $r))))
        ->assertDontSee('Palpitations');
});

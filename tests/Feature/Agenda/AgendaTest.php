<?php

use App\Enums\Role;
use App\Models\RendezVous;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 07:00', 'Africa/Tunis')); // lundi
    $this->seed(DatabaseSeeder::class);
    $this->benali = User::where('email', 'dr.benali@demo.medlink.tn')->sole();
});

/** @return list<string> dates (Y-m-d, heure de Tunis) des créneaux d'une réponse */
function slotDates(array $creneaux): array
{
    return collect($creneaux)
        ->map(fn (array $c) => CarbonImmutable::parse($c['debut'])->setTimezone('Africa/Tunis')->toDateString())
        ->unique()->values()->all();
}

it('renders the week view with slots, absences and closures', function () {
    $this->actingAs($this->benali)
        ->get(route('praticien.agenda'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('praticien/agenda')
            ->where('fiche', true)
            ->where('agenda.vue', 'semaine')
            ->where('agenda.debut', '2026-10-12')
            ->where('agenda.fin', '2026-10-19')
            ->has('agenda.cliniques', 3)
            ->where('agenda.creneaux', fn ($creneaux) => slotDates($creneaux->all()) === ['2026-10-12', '2026-10-14', '2026-10-17'])
            ->where('agenda.creneaux.0.debut', '2026-10-12T08:00:00+01:00')
            ->where('agenda.fermetures', fn ($fermetures) => collect($fermetures)->pluck('date')->unique()->values()->all() === ['2026-10-15'])
            ->has('agenda.fermetures.0.libelle'));
});

it('shows absences overlapping the period', function () {
    $this->actingAs($this->benali)
        ->get(route('praticien.agenda', ['date' => '2026-10-19']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.debut', '2026-10-19')
            ->has('agenda.absences', 1)
            ->where('agenda.absences.0.cliniqueId', null)
            ->where('agenda.creneaux', fn ($creneaux) => ! in_array('2026-10-19', slotDates($creneaux->all()), true)));
});

it('renders the day view', function () {
    $this->actingAs($this->benali)
        ->get(route('praticien.agenda', ['vue' => 'jour', 'date' => '2026-10-14']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.vue', 'jour')
            ->where('agenda.debut', '2026-10-14')
            ->where('agenda.fin', '2026-10-15')
            ->where('agenda.precedent', '2026-10-13')
            ->where('agenda.suivant', '2026-10-15')
            ->where('agenda.creneaux', fn ($creneaux) => slotDates($creneaux->all()) === ['2026-10-14']));
});

it('rejects malformed or out-of-range agenda parameters with 422', function (array $query) {
    $this->actingAs($this->benali)
        ->get(route('praticien.agenda', $query))
        ->assertStatus(422);
})->with([
    'date illisible' => [['date' => 'abc']],
    'vue inconnue' => [['vue' => 'mois']],
    'trop loin' => [['date' => '2026-12-11']],
    'trop ancien' => [['date' => '2026-09-11']],
    'tableau' => [['date' => ['2026-10-12']]],
]);

it('nulls navigation beyond the bounds', function () {
    $this->actingAs($this->benali)
        ->get(route('praticien.agenda', ['date' => '2026-12-07']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.debut', '2026-12-07')
            ->where('agenda.suivant', null)
            ->where('agenda.precedent', '2026-11-30'));

    $this->actingAs($this->benali)
        ->get(route('praticien.agenda', ['date' => '2026-09-14']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.debut', '2026-09-14')
            ->where('agenda.precedent', null)
            ->where('agenda.suivant', '2026-09-21'));
});

it('shows a notice without a practitioner record', function () {
    $this->actingAs(userWithRole(Role::Praticien))
        ->get(route('praticien.agenda'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('fiche', false)
            ->where('agenda', null));
});

it('is forbidden to other roles', function (Role $role) {
    $this->actingAs(userWithRole($role))
        ->get(route('praticien.agenda'))
        ->assertForbidden();
})->with([Role::Administratif, Role::Patient, Role::Dsi]);

it('shows booked appointments with the reason and hides their slot', function () {
    $fiche = $this->benali->praticien;
    $debut = CarbonImmutable::parse('2026-10-12 08:00', 'Africa/Tunis');
    $rdv = RendezVous::factory()->create([
        'praticien_id' => $fiche->id,
        'clinique_id' => $fiche->cliniques()->where('nom', 'Tunis')->value('cliniques.id'),
        'debut' => $debut, 'fin' => $debut->addMinutes(20), 'motif' => 'Renouvellement',
    ]);

    $this->actingAs($this->benali)
        ->get(route('praticien.agenda'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('agenda.rendezVous.0.id', $rdv->id)
            ->where('agenda.rendezVous.0.debut', '2026-10-12T08:00:00+01:00')
            ->where('agenda.rendezVous.0.motif', 'Renouvellement')
            ->where('agenda.rendezVous.0.statut', 'confirme')
            ->has('agenda.rendezVous.0.patientNom')
            ->where('agenda.creneaux.0.debut', '2026-10-12T08:20:00+01:00'));
});

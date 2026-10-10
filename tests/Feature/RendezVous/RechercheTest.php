<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RendezVous;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function ouvrir(Praticien $fiche, string $clinique, int $jour, int $debut, int $fin): void
{
    Disponibilite::create([
        'praticien_id' => $fiche->id,
        'clinique_id' => Clinique::where('nom', $clinique)->sole()->id,
        'jour_semaine' => $jour,
        'debut_minutes' => $debut,
        'fin_minutes' => $fin,
    ]);
}

/** @return list<string> Débuts (« Y-m-d H:i », heure de Tunis) de tous les créneaux affichés. */
function creneauxAffiches(array $jours): array
{
    return collect($jours)
        ->flatMap(fn (array $jour) => $jour['creneaux'])
        ->map(fn (array $creneau) => CarbonImmutable::parse($creneau['debut'])->setTimezone('Africa/Tunis')->format('Y-m-d H:i'))
        ->all();
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 07:00', 'Africa/Tunis')); // lundi
    $this->generaliste = praticienWithFiche(['Tunis', 'Sousse'])->praticien;
    $this->cardiologue = praticienWithFiche(['Sousse'], 'Cardiologie', 30)->praticien;
    ouvrir($this->generaliste, 'Tunis', 1, 540, 580);   // lundi 09:00–09:40
    ouvrir($this->generaliste, 'Sousse', 3, 600, 640);  // mercredi 10:00–10:40
    ouvrir($this->cardiologue, 'Sousse', 2, 540, 600);  // mardi 09:00–10:00
    $this->compte = userWithRole(Role::Patient);
    Patient::factory()->create(['user_id' => $this->compte->id]);
});

function rechercher(User $compte, array $query = [])
{
    return test()->actingAs($compte)->get(route('patient.rendez-vous.create', $query));
}

it('lists the free slots of the week from the chosen date', function () {
    rechercher($this->compte)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/rendez-vous/nouveau')
            ->where('filtres.date', '2026-10-12')
            ->has('jours', 7)
            ->where('jours', fn ($jours) => creneauxAffiches($jours->all()) === [
                '2026-10-12 09:00', '2026-10-12 09:20',
                '2026-10-13 09:00', '2026-10-13 09:30',
                '2026-10-14 10:00', '2026-10-14 10:20',
            ])
            ->where('jours.0.creneaux.0.praticienNom', $this->generaliste->user->name)
            ->where('jours.0.creneaux.0.specialite', 'Médecine générale')
            ->where('jours.0.creneaux.0.cliniqueNom', 'Tunis')
            ->where('suivant', '2026-10-19')
            ->where('precedent', null));
});

it('gives the date picker the search window, so a past date cannot be chosen', function () {
    $horizon = (int) config('medlink.agenda.horizon_weeks');

    rechercher($this->compte)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bornes.min', '2026-10-12')
            ->where('bornes.max', CarbonImmutable::parse('2026-10-12')->addWeeks($horizon)->toDateString()));
});

it('filters by specialty, clinic and practitioner', function (string $filtre, array $attendus) {
    $query = match ($filtre) {
        'spécialité' => ['specialite' => $this->cardiologue->specialite_id],
        'clinique' => ['clinique' => Clinique::where('nom', 'Tunis')->value('id')],
        'praticien' => ['praticien' => $this->generaliste->id],
    };

    rechercher($this->compte, $query)->assertInertia(fn (Assert $page) => $page
        ->where('jours', fn ($jours) => creneauxAffiches($jours->all()) === $attendus));
})->with([
    'spécialité' => ['spécialité', ['2026-10-13 09:00', '2026-10-13 09:30']],
    'clinique' => ['clinique', ['2026-10-12 09:00', '2026-10-12 09:20']],
    'praticien' => ['praticien', ['2026-10-12 09:00', '2026-10-12 09:20', '2026-10-14 10:00', '2026-10-14 10:20']],
]);

it('does not offer a booked slot', function () {
    RendezVous::factory()->create([
        'praticien_id' => $this->generaliste->id,
        'clinique_id' => Clinique::where('nom', 'Tunis')->value('id'),
        'debut' => CarbonImmutable::parse('2026-10-12 09:00', 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse('2026-10-12 09:20', 'Africa/Tunis'),
    ]);

    rechercher($this->compte, ['praticien' => $this->generaliste->id, 'clinique' => Clinique::where('nom', 'Tunis')->value('id')])
        ->assertInertia(fn (Assert $page) => $page->where('jours', fn ($jours) => creneauxAffiches($jours->all()) === ['2026-10-12 09:20']));
});

it('does not offer slots starting within the minimum delay', function () {
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 08:10', 'Africa/Tunis'));

    rechercher($this->compte, ['clinique' => Clinique::where('nom', 'Tunis')->value('id')])
        ->assertInertia(fn (Assert $page) => $page->where('jours', fn ($jours) => creneauxAffiches($jours->all()) === ['2026-10-12 09:20']));
});

it('hides inactive practitioners, specialties and clinics', function (string $cas) {
    match ($cas) {
        'compte désactivé' => $this->cardiologue->user->update(['status' => UserStatus::Disabled]),
        'spécialité inactive' => $this->cardiologue->specialite->update(['active' => false]),
        'clinique inactive' => Clinique::where('nom', 'Sousse')->update(['active' => false]),
    };

    rechercher($this->compte)->assertInertia(fn (Assert $page) => $page
        ->where('options.praticiens', fn ($praticiens) => ! collect($praticiens)->contains('id', $this->cardiologue->id))
        ->where('jours', fn ($jours) => ! in_array('2026-10-13 09:00', creneauxAffiches($jours->all()), true)));
})->with(['compte désactivé', 'spécialité inactive', 'clinique inactive']);

it('rejects unreadable or out-of-window parameters', function (array $query) {
    rechercher($this->compte, $query)->assertStatus(422);
})->with([
    'date illisible' => [['date' => 'abc']],
    'date lointaine' => [['date' => '2099-01-01']],
    'date passée' => [['date' => '2026-10-11']],
    'tableau' => [['date' => ['2026-10-12']]],
    'praticien illisible' => [['praticien' => 'abc']],
]);

it('is reserved to patients', function (Role $role) {
    rechercher(userWithRole($role))->assertForbidden();
})->with([Role::Praticien, Role::Administratif, Role::Dsi]);

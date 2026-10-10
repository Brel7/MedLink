<?php

use App\Enums\Role;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

function tunisA(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'Africa/Tunis');
}

function rdvLe(Patient $patient, string $debut, array $extra = []): RendezVous
{
    return RendezVous::factory()->create([
        'patient_id' => $patient->id,
        'debut' => tunisA($debut),
        'fin' => tunisA($debut)->addMinutes(20),
        'motif' => 'Suivi',
        ...$extra,
    ]);
}

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(tunisA('2026-10-12 08:00'));
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
});

it('lists upcoming appointments soonest first and past ones latest first', function () {
    $loin = rdvLe($this->patient, '2026-10-20 09:00');
    $proche = rdvLe($this->patient, '2026-10-14 09:00');
    $ancien = rdvLe($this->patient, '2026-09-01 09:00');
    $recent = rdvLe($this->patient, '2026-10-05 09:00', ['statut' => 'non_honore']);
    $annule = rdvLe($this->patient, '2026-10-30 09:00', ['statut' => 'annule', 'annule_par' => 'patient', 'annule_le' => now()]);

    $this->actingAs($this->compte)
        ->get(route('patient.rendez-vous.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/rendez-vous/index')
            ->where('aVenir', fn ($liste) => collect($liste)->pluck('id')->all() === [$proche->id, $loin->id])
            ->where('passes', fn ($liste) => collect($liste)->pluck('id')->all() === [$annule->id, $recent->id, $ancien->id])
            ->where('aVenir.0.motif', 'Suivi')
            ->where('aVenir.0.statut', 'confirme')
            ->has('aVenir.0.clinique.nom')
            ->has('aVenir.0.praticienNom')
            ->has('aVenir.0.specialite'));
});

it('only shows the appointments of the signed-in record', function () {
    rdvLe(Patient::factory()->create(), '2026-10-14 09:00');

    $this->actingAs($this->compte)
        ->get(route('patient.rendez-vous.index'))
        ->assertInertia(fn (Assert $page) => $page->has('aVenir', 0)->has('passes', 0));
});

it('marks appointments within 24 hours as no longer modifiable online', function () {
    rdvLe($this->patient, '2026-10-13 07:30');
    rdvLe($this->patient, '2026-10-13 08:00');

    $this->actingAs($this->compte)
        ->get(route('patient.rendez-vous.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('aVenir.0.modifiable', false)
            ->where('aVenir.1.modifiable', true));
});

it('shows the next confirmed appointment on the patient home', function () {
    rdvLe($this->patient, '2026-10-20 09:00');
    $prochain = rdvLe($this->patient, '2026-10-14 09:00');
    rdvLe($this->patient, '2026-10-13 09:00', ['statut' => 'annule', 'annule_par' => 'patient', 'annule_le' => now()]);

    $this->actingAs($this->compte)
        ->get(route('patient.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('prochainRendezVous.id', $prochain->id)
            ->where('prochainRendezVous.debut', '2026-10-14T09:00:00+01:00'));
});

it('returns to the list after booking', function () {
    $fiche = praticienWithFiche(['Tunis'])->praticien;
    Disponibilite::create([
        'praticien_id' => $fiche->id, 'clinique_id' => $fiche->cliniques()->value('cliniques.id'),
        'jour_semaine' => 1, 'debut_minutes' => 540, 'fin_minutes' => 600,
    ]);

    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), [
            'praticien_id' => $fiche->id,
            'clinique_id' => $fiche->cliniques()->value('cliniques.id'),
            'debut' => '2026-10-12T09:00:00+01:00',
        ])
        ->assertRedirect(route('patient.rendez-vous.index'));
});

it('is reserved to patients', function (Role $role) {
    $this->actingAs(userWithRole($role))->get(route('patient.rendez-vous.index'))->assertForbidden();
})->with([Role::Praticien, Role::Administratif]);

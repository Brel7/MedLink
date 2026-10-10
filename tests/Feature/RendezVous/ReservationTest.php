<?php

use App\Enums\Role;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\Patient;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Carbon::setTestNow(CarbonImmutable::parse('2026-10-12 07:00', 'Africa/Tunis')); // lundi
    $this->fiche = praticienWithFiche(['Tunis'])->praticien;
    $this->tunis = Clinique::where('nom', 'Tunis')->sole();
    Disponibilite::create([
        'praticien_id' => $this->fiche->id, 'clinique_id' => $this->tunis->id,
        'jour_semaine' => 1, 'debut_minutes' => 540, 'fin_minutes' => 600,
    ]);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
});

function reservation(array $overrides = []): array
{
    return [
        'praticien_id' => test()->fiche->id,
        'clinique_id' => test()->tunis->id,
        'debut' => '2026-10-12T09:00:00+01:00',
        'motif' => 'Contrôle annuel',
        ...$overrides,
    ];
}

it('books a slot and returns to the patient space', function () {
    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), reservation())
        ->assertRedirect(route('patient.rendez-vous.index'))
        ->assertSessionHasNoErrors();

    $rdv = RendezVous::sole();
    expect($rdv->patient_id)->toBe($this->patient->id)
        ->and($rdv->motif)->toBe('Contrôle annuel');
});

it('accepts the same instant written in another offset', function () {
    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), reservation(['debut' => '2026-10-12T08:00:00+00:00']))
        ->assertSessionHasNoErrors();

    expect(DB::selectOne("select to_char(debut at time zone 'UTC', 'HH24:MI') as d from rendez_vous")->d)->toBe('08:00');
});

it('refuses a forged start time without a server error', function (mixed $debut, string $champ) {
    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), reservation(['debut' => $debut]))
        ->assertRedirect()
        ->assertSessionHasErrors($champ);

    expect(RendezVous::count())->toBe(0);
})->with([
    'hors grille' => ['2026-10-12T09:07:00+01:00', 'debut'],
    'illisible' => ['demain matin', 'debut'],
    'sans décalage' => ['2026-10-12 09:00:00', 'debut'],
    'tableau' => [['2026-10-12T09:00:00+01:00'], 'debut'],
]);

it('validates the other fields', function (array $overrides, string $champ) {
    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), reservation($overrides))
        ->assertSessionHasErrors($champ);
})->with([
    'praticien inconnu' => [['praticien_id' => 999999], 'praticien_id'],
    'clinique inconnue' => [['clinique_id' => 999999], 'clinique_id'],
    'motif trop long' => [['motif' => str_repeat('a', 501)], 'motif'],
]);

it('forbids booking for an account without a patient record', function () {
    $this->actingAs(userWithRole(Role::Patient))
        ->post(route('patient.rendez-vous.store'), reservation())
        ->assertForbidden();
});

it('returns 404 when rescheduling an appointment of another patient', function () {
    $autre = RendezVous::factory()->create();

    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), reservation(['remplace_id' => $autre->id]))
        ->assertNotFound();

    expect($autre->fresh()->statut->value)->toBe('confirme');
});

it('is reserved to patients', function () {
    $this->actingAs(userWithRole(Role::Administratif))
        ->post(route('patient.rendez-vous.store'), reservation())
        ->assertForbidden();
});

it('ignores a patient id injected in the form', function () {
    $autre = Patient::factory()->create();

    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), reservation(['patient_id' => $autre->id]))
        ->assertSessionHasNoErrors();

    expect(RendezVous::sole()->patient_id)->toBe($this->patient->id);
});

it('throttles bookings to 10 per minute per account', function () {
    foreach (range(1, 10) as $essai) {
        $this->actingAs($this->compte)
            ->post(route('patient.rendez-vous.store'), reservation(['debut' => 'forgé']))
            ->assertRedirect();
    }

    $this->actingAs($this->compte)
        ->post(route('patient.rendez-vous.store'), reservation(['debut' => 'forgé']))
        ->assertTooManyRequests();
});

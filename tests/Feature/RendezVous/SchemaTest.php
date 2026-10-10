<?php

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Models\Clinique;
use App\Models\Patient;
use App\Models\Praticien;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Garanties tenues par PostgreSQL lui-même (RG-01) : les insertions passent en SQL brut, sans
 * modèle ni validation applicative.
 */
function rdvState(callable $statement): ?string
{
    try {
        DB::transaction(fn () => $statement());
    } catch (QueryException $e) {
        return (string) $e->getCode();
    }

    return null;
}

function rdvConstraint(callable $statement): ?string
{
    try {
        DB::transaction(fn () => $statement());
    } catch (QueryException $e) {
        return preg_match('/constraint "([^"]+)"/', $e->getMessage(), $m) === 1 ? $m[1] : null;
    }

    return null;
}

function rdvRow(Patient $patient, Praticien $praticien, Clinique $clinique, string $debut, string $fin, array $extra = []): array
{
    return [
        'patient_id' => $patient->id,
        'praticien_id' => $praticien->id,
        'clinique_id' => $clinique->id,
        'debut' => $debut,
        'fin' => $fin,
        'statut' => 'confirme',
        'created_at' => now(),
        'updated_at' => now(),
        ...$extra,
    ];
}

beforeEach(function () {
    $this->tunis = Clinique::factory()->create(['nom' => 'Tunis']);
    $this->sousse = Clinique::factory()->create(['nom' => 'Sousse']);
    $this->praticien = Praticien::factory()->create();
    $this->praticien->cliniques()->attach([$this->tunis->id, $this->sousse->id]);
    $this->patient = Patient::factory()->create();
    $this->autrePatient = Patient::factory()->create();
});

it('refuses two confirmed appointments overlapping for the same practitioner, even in two clinics', function () {
    DB::table('rendez_vous')->insert(rdvRow($this->patient, $this->praticien, $this->tunis, '2026-10-20 08:00:00+00', '2026-10-20 08:20:00+00'));

    expect(rdvConstraint(fn () => DB::table('rendez_vous')->insert(
        rdvRow($this->autrePatient, $this->praticien, $this->sousse, '2026-10-20 08:10:00+00', '2026-10-20 08:30:00+00'),
    )))->toBe('rendez_vous_praticien_no_overlap');
});

it('refuses two confirmed appointments overlapping for the same patient', function () {
    $autre = Praticien::factory()->create();
    $autre->cliniques()->attach($this->tunis->id);
    DB::table('rendez_vous')->insert(rdvRow($this->patient, $this->praticien, $this->tunis, '2026-10-20 08:00:00+00', '2026-10-20 08:20:00+00'));

    expect(rdvConstraint(fn () => DB::table('rendez_vous')->insert(
        rdvRow($this->patient, $autre, $this->tunis, '2026-10-20 08:00:00+00', '2026-10-20 08:30:00+00'),
    )))->toBe('rendez_vous_patient_no_overlap');
});

it('lets a cancelled appointment free its slot', function () {
    DB::table('rendez_vous')->insert(rdvRow($this->patient, $this->praticien, $this->tunis, '2026-10-20 08:00:00+00', '2026-10-20 08:20:00+00', [
        'statut' => 'annule', 'annule_par' => 'patient', 'annule_le' => now(),
    ]));

    expect(rdvState(fn () => DB::table('rendez_vous')->insert(
        rdvRow($this->autrePatient, $this->praticien, $this->tunis, '2026-10-20 08:00:00+00', '2026-10-20 08:20:00+00'),
    )))->toBeNull();
});

it('requires annule_par and annule_le exactly when cancelled', function (array $extra) {
    expect(rdvState(fn () => DB::table('rendez_vous')->insert(
        rdvRow($this->patient, $this->praticien, $this->tunis, '2026-10-20 08:00:00+00', '2026-10-20 08:20:00+00', $extra),
    )))->toBe('23514');
})->with([
    'annulé sans auteur' => [['statut' => 'annule', 'annule_le' => '2026-10-10 10:00:00+00']],
    'annulé sans date' => [['statut' => 'annule', 'annule_par' => 'patient']],
    'confirmé avec auteur' => [['annule_par' => 'patient', 'annule_le' => '2026-10-10 10:00:00+00']],
]);

it('rejects an unknown status, a dsi canceller and an empty period', function (array $extra) {
    expect(rdvState(fn () => DB::table('rendez_vous')->insert(
        rdvRow($this->patient, $this->praticien, $this->tunis, '2026-10-20 08:00:00+00', '2026-10-20 08:20:00+00', $extra),
    )))->toBe('23514');
})->with([
    'statut inconnu' => [['statut' => 'en_attente']],
    'annulé par le DSI' => [['statut' => 'annule', 'annule_par' => 'dsi', 'annule_le' => '2026-10-10 10:00:00+00']],
    'fin avant début' => [['fin' => '2026-10-20 07:00:00+00']],
]);

it('stores the reason encrypted', function () {
    $rdv = RendezVous::factory()->create(['motif' => 'Douleurs thoraciques']);

    expect(DB::table('rendez_vous')->where('id', $rdv->id)->value('motif'))->not->toContain('Douleurs')
        ->and($rdv->fresh()->motif)->toBe('Douleurs thoraciques');
});

it('stores bounds as absolute instants', function () {
    $rdv = RendezVous::factory()->create([
        'debut' => CarbonImmutable::parse('2026-10-20 09:00', 'Africa/Tunis'),
        'fin' => CarbonImmutable::parse('2026-10-20 09:20', 'Africa/Tunis'),
    ]);

    expect(DB::selectOne("select to_char(debut at time zone 'UTC', 'YYYY-MM-DD HH24:MI') as d from rendez_vous where id = ?", [$rdv->id])->d)
        ->toBe('2026-10-20 08:00')
        ->and($rdv->fresh()->debut->setTimezone('Africa/Tunis')->format('H:i'))->toBe('09:00');
});

it('casts status and canceller to enums', function () {
    $rdv = RendezVous::factory()->annule(Role::Praticien)->create();

    expect($rdv->fresh()->statut)->toBe(StatutRendezVous::Annule)
        ->and($rdv->fresh()->annule_par)->toBe(Role::Praticien)
        ->and(RendezVous::confirmes()->count())->toBe(0);
});

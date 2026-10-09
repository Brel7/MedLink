<?php

use App\Models\Clinique;
use App\Models\Praticien;
use App\Models\Specialite;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Garanties tenues par PostgreSQL lui-même (RG-05) : les insertions passent en SQL brut, sans
 * modèle ni validation applicative.
 */
function sqlState(callable $statement): ?string
{
    try {
        DB::transaction(fn () => $statement());
    } catch (QueryException $e) {
        return (string) $e->getCode();
    }

    return null;
}

function rangeRow(Praticien $praticien, Clinique $clinique, int $debut, int $fin, int $jour = 1): array
{
    return [
        'praticien_id' => $praticien->id,
        'clinique_id' => $clinique->id,
        'jour_semaine' => $jour,
        'debut_minutes' => $debut,
        'fin_minutes' => $fin,
        'created_at' => now(),
        'updated_at' => now(),
    ];
}

beforeEach(function () {
    $this->tunis = Clinique::factory()->create(['nom' => 'Tunis']);
    $this->sousse = Clinique::factory()->create(['nom' => 'Sousse']);
    $this->praticien = Praticien::factory()->create();
    $this->praticien->cliniques()->attach([$this->tunis->id, $this->sousse->id]);
});

it('rejects overlapping availability across two clinics', function () {
    DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->tunis, 480, 720));

    expect(sqlState(fn () => DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->sousse, 600, 780))))
        ->toBe('23P01');
});

it('accepts adjacent availability in the same clinic', function () {
    DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->tunis, 480, 720));

    expect(sqlState(fn () => DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->tunis, 720, 780))))
        ->toBeNull();
});

it('rejects two clinics on the same day less than one hour apart', function (int $debut, int $fin) {
    DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->tunis, 480, 720));

    expect(sqlState(fn () => DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->sousse, $debut, $fin))))
        ->toBe('23P01');
})->with([
    'juste après' => [720, 780],
    '55 minutes après' => [775, 840],
    'juste avant' => [420, 450],
]);

it('accepts two clinics on the same day one hour apart, or on different days', function () {
    DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->tunis, 480, 720));

    expect(sqlState(fn () => DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->sousse, 780, 840))))->toBeNull()
        ->and(sqlState(fn () => DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->sousse, 480, 720, 2))))->toBeNull();
});

it('constrains travel times between clinics', function (array $row) {
    expect(sqlState(fn () => DB::table('trajets')->insert([
        'clinique_a_id' => $this->tunis->id,
        'clinique_b_id' => $this->sousse->id,
        'duree_minutes' => 180,
        'created_at' => now(),
        'updated_at' => now(),
        ...$row,
    ])))->toBe('23514');
})->with([
    'paire inversée' => fn () => ['clinique_a_id' => test()->sousse->id, 'clinique_b_id' => test()->tunis->id],
    'moins d’une heure' => [['duree_minutes' => 45]],
    'pas de 5 minutes' => [['duree_minutes' => 182]],
]);

it('rejects availability in a clinic the practitioner is not attached to', function () {
    $sfax = Clinique::factory()->create(['nom' => 'Sfax']);

    expect(sqlState(fn () => DB::table('disponibilites')->insert(rangeRow($this->praticien, $sfax, 480, 720))))
        ->toBe('23503');
});

it('rejects invalid availability bounds', function (int $debut, int $fin) {
    expect(sqlState(fn () => DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->tunis, $debut, $fin))))
        ->toBe('23514');
})->with([
    'début après la fin' => [720, 480],
    'avant 07:00' => [400, 500],
    'pas de 5 minutes' => [480, 722],
    'après 21:00' => [1200, 1265],
]);

it('rejects overlapping absences', function () {
    $row = fn (string $debut, string $fin) => [
        'praticien_id' => $this->praticien->id,
        'clinique_id' => null,
        'debut' => $debut,
        'fin' => $fin,
        'created_at' => now(),
        'updated_at' => now(),
    ];
    DB::table('absences')->insert($row('2026-11-02 08:00+01', '2026-11-04 08:00+01'));

    expect(sqlState(fn () => DB::table('absences')->insert($row('2026-11-03 08:00+01', '2026-11-05 08:00+01'))))
        ->toBe('23P01');
});

it('rejects detaching a clinic that still has availability', function () {
    DB::table('disponibilites')->insert(rangeRow($this->praticien, $this->sousse, 480, 720));

    expect(sqlState(fn () => DB::table('clinique_praticien')
        ->where('praticien_id', $this->praticien->id)
        ->where('clinique_id', $this->sousse->id)
        ->delete()))->toBe('23001');
});

it('rejects a specialty duration outside 10..120 or not multiple of 5', function (int $duree) {
    expect(sqlState(fn () => DB::table('specialites')->insert([
        'libelle' => "Test {$duree}",
        'duree_minutes' => $duree,
        'active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ])))->toBe('23514');
})->with([5, 125, 22]);

it('rejects two closures of the same clinic on the same date', function () {
    $row = ['clinique_id' => $this->tunis->id, 'date' => '2026-10-15', 'libelle' => 'Fête', 'created_at' => now(), 'updated_at' => now()];
    DB::table('fermetures')->insert($row);

    expect(sqlState(fn () => DB::table('fermetures')->insert($row)))->toBe('23505');
});

it('keeps the specialty factory valid', function () {
    expect(Specialite::factory()->create()->duree_minutes % 5)->toBe(0);
});

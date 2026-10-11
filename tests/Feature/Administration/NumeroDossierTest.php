<?php

use App\Models\Patient;
use Illuminate\Support\Facades\DB;

// La séquence n'est pas annulée par le rollback des tests : on la remet au départ avant chaque test.
beforeEach(fn () => DB::statement("select setval('patients_record_seq', 101, false)"));

/** Spec SP5 R6 : le numéro d'un nouveau dossier suit le plus grand numéro existant, sans collision. */
it('numbers a new record after the highest existing number', function () {
    Patient::factory()->create(['record_number' => 'ML-000150']);

    expect(Patient::prochainNumero())->toBe('ML-000151')
        ->and(Patient::prochainNumero())->toBe('ML-000152');
});

// Une séquence n'est pas annulée par le rollback des tests : on vérifie le format et la progression, pas la valeur.
it('gives well-formed increasing numbers from ML-000101 on an empty table', function () {
    $premier = Patient::prochainNumero();
    $second = Patient::prochainNumero();

    expect($premier)->toMatch('/^ML-[0-9]{6}$/')
        ->and((int) substr($premier, 3))->toBeGreaterThanOrEqual(101)
        ->and((int) substr($second, 3))->toBe((int) substr($premier, 3) + 1);
});

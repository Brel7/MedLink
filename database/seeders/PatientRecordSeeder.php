<?php

namespace Database\Seeders;

use App\Models\Patient;
use Illuminate\Database\Seeder;

/**
 * Dossiers patients fictifs non activés (CDC §9.3 : injectés par script au Sprint 1).
 * Codes d'activation : php artisan medlink:activation-code ML-000101
 */
class PatientRecordSeeder extends Seeder
{
    public function run(): void
    {
        $records = [
            ['ML-000101', 'Amel', 'Ben Salah', '1988-03-12'],
            ['ML-000102', 'Youssef', 'Trabelsi', '1975-11-02'],
            ['ML-000103', 'Salma', 'Gharbi', '1996-07-23'],
            ['ML-000104', 'Karim', 'Jaziri', '1969-01-30'],
            ['ML-000105', 'Nour', 'Mansouri', '2001-09-15'],
        ];

        foreach ($records as [$number, $first, $last, $birth]) {
            Patient::firstOrCreate(['record_number' => $number], [
                'first_name' => $first,
                'last_name' => $last,
                'birth_date' => $birth,
                // Dossiers de démonstration : identité réputée contrôlée en clinique (RG-09).
                'identite_controlee_le' => now(),
            ]);
        }
    }
}

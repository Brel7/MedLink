<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Données de démonstration, fictives uniquement.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            PatientRecordSeeder::class,
            DemoStaffSeeder::class,
            ReferentielSeeder::class,
            AgendaDemoSeeder::class,
            RendezVousDemoSeeder::class,
            DossierDemoSeeder::class,
            BackOfficeDemoSeeder::class,
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Models\Absence;
use App\Models\Clinique;
use App\Models\Disponibilite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Semaines types de démonstration (données fictives). Dr Ben Ali exerce sur les trois sites pour
 * montrer l'agenda unifié ; il a une absence la semaine suivante.
 */
class AgendaDemoSeeder extends Seeder
{
    /** email => liste de [clinique, jour ISO, début, fin] en minutes */
    private const PLAGES = [
        'dr.benali@demo.medlink.tn' => [
            ['Tunis', 1, 480, 720],
            ['Tunis', 3, 480, 720],
            ['Sousse', 4, 540, 780],
            ['Sousse', 4, 840, 1020],
            ['Sfax', 6, 510, 750],
        ],
        'dr.haddad@demo.medlink.tn' => [
            ['Sousse', 2, 540, 720],
            ['Sfax', 5, 540, 720],
        ],
        'praticien.sans-mfa@demo.medlink.tn' => [
            ['Tunis', 2, 480, 720],
            ['Tunis', 4, 480, 720],
        ],
    ];

    public function run(): void
    {
        $cliniques = Clinique::pluck('id', 'nom');

        foreach (self::PLAGES as $email => $plages) {
            $fiche = User::where('email', $email)->first()?->praticien;
            if ($fiche === null) {
                continue;
            }

            foreach ($plages as [$clinique, $jour, $debut, $fin]) {
                Disponibilite::firstOrCreate(
                    ['praticien_id' => $fiche->id, 'jour_semaine' => $jour, 'debut_minutes' => $debut],
                    ['clinique_id' => $cliniques[$clinique], 'fin_minutes' => $fin],
                );
            }
        }

        $benali = User::where('email', 'dr.benali@demo.medlink.tn')->first()?->praticien;
        if ($benali !== null && ! $benali->absences()->exists()) {
            $lundi = CarbonImmutable::now((string) config('medlink.agenda.timezone'))->startOfWeek()->addWeek();
            Absence::create(['praticien_id' => $benali->id, 'debut' => $lundi, 'fin' => $lundi->addDay()]);
        }
    }
}

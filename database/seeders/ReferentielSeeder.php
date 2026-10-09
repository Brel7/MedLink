<?php

namespace Database\Seeders;

use App\Models\Clinique;
use App\Models\Fermeture;
use App\Models\Praticien;
use App\Models\Specialite;
use App\Models\Trajet;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Référentiel de démonstration (données fictives) : les 3 cliniques, les 3 spécialités, les fiches
 * des praticiens de démo et les jours fériés tunisiens à date fixe à venir.
 */
class ReferentielSeeder extends Seeder
{
    private const CLINIQUES = [
        'Tunis' => ['adresse' => '12, avenue de la Liberté, Tunis', 'couleur' => '#1F6F8B'],
        'Sousse' => ['adresse' => '45, boulevard du 14 Janvier, Sousse', 'couleur' => '#2E8B57'],
        'Sfax' => ['adresse' => '8, route de Gremda, Sfax', 'couleur' => '#B5651D'],
    ];

    private const SPECIALITES = ['Médecine générale' => 20, 'Cardiologie' => 30, 'Pédiatrie' => 20];

    private const FICHES = [
        'dr.benali@demo.medlink.tn' => ['Médecine générale', ['Tunis', 'Sousse', 'Sfax']],
        'dr.haddad@demo.medlink.tn' => ['Cardiologie', ['Sousse', 'Sfax']],
        'praticien.sans-mfa@demo.medlink.tn' => ['Pédiatrie', ['Tunis']],
    ];

    /** Temps de trajet en minutes (route), fixés avec la Direction. */
    private const TRAJETS = [['Tunis', 'Sousse', 180], ['Sousse', 'Sfax', 180], ['Tunis', 'Sfax', 210]];

    private const FERIES = [
        '2026-10-15' => 'Fête de l’Évacuation',
        '2026-12-17' => 'Fête de la Révolution',
        '2027-01-01' => 'Jour de l’an',
        '2027-03-20' => 'Fête de l’Indépendance',
    ];

    public function run(): void
    {
        $cliniques = collect(self::CLINIQUES)->map(fn (array $attributs, string $nom) => Clinique::updateOrCreate(
            ['nom' => $nom],
            ['ville' => $nom, ...$attributs],
        ));

        $specialites = collect(self::SPECIALITES)->map(fn (int $duree, string $libelle) => Specialite::updateOrCreate(
            ['libelle' => $libelle],
            ['duree_minutes' => $duree],
        ));

        foreach (self::FICHES as $email => [$specialite, $noms]) {
            $user = User::where('email', $email)->first();
            if ($user === null) {
                continue;
            }

            $fiche = Praticien::updateOrCreate(['user_id' => $user->id], ['specialite_id' => $specialites[$specialite]->id]);
            $fiche->cliniques()->syncWithoutDetaching(collect($noms)->map(fn (string $nom) => $cliniques[$nom]->id)->all());
        }

        foreach (self::TRAJETS as [$a, $b, $minutes]) {
            [$x, $y] = [$cliniques[$a]->id, $cliniques[$b]->id];
            Trajet::firstOrCreate(
                ['clinique_a_id' => min($x, $y), 'clinique_b_id' => max($x, $y)],
                ['duree_minutes' => $minutes],
            );
        }

        foreach (self::FERIES as $date => $libelle) {
            if ($date < today()->toDateString()) {
                continue;
            }

            foreach ($cliniques as $clinique) {
                Fermeture::firstOrCreate(['clinique_id' => $clinique->id, 'date' => $date], ['libelle' => $libelle]);
            }
        }
    }
}

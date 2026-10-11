<?php

namespace App\Console\Commands;

use App\Exploitation\EchecSauvegarde;
use App\Exploitation\Restauration;
use App\Models\Sauvegarde;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sauvegardes:restaurer {archive? : Nom du fichier, la dernière sauvegarde réussie par défaut} {--cle= : Chemin de la clé privée age du DSI}')]
#[Description('Restaure une sauvegarde dans une base jetable et la compare à son manifeste (SEC-11)')]
class RestaurerSauvegarde extends Command
{
    public function handle(Restauration $restauration): int
    {
        $cle = (string) $this->option('cle');
        if ($cle === '') {
            $this->error('Option --cle obligatoire : chemin de la clé privée age, gardée hors du serveur.');

            return self::FAILURE;
        }

        $archive = $this->argument('archive');
        $sauvegarde = Sauvegarde::where('statut', Sauvegarde::REUSSIE)
            ->when(is_string($archive), fn ($requete) => $requete->where('fichier', $archive))
            ->latest('debut')
            ->first();
        if ($sauvegarde === null) {
            $this->error('Aucune sauvegarde réussie correspondante.');

            return self::FAILURE;
        }

        try {
            $resultat = $restauration->tester($sauvegarde, $cle);
        } catch (EchecSauvegarde $echec) {
            $this->error($echec->getMessage());

            return self::FAILURE;
        }

        if (! $resultat['conforme']) {
            $this->error("Restauration de {$sauvegarde->fichier} non conforme :");
            foreach ($resultat['ecarts'] as $ecart) {
                $this->line("  - {$ecart}");
            }

            return self::FAILURE;
        }

        $this->info("Restauration de {$sauvegarde->fichier} conforme au manifeste en {$resultat['duree_s']} s.");

        return self::SUCCESS;
    }
}

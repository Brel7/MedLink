<?php

namespace App\Console\Commands;

use App\Exploitation\VerificationCopieDistante;
use App\Models\Sauvegarde;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sauvegardes:verifier')]
#[Description('Relit la copie hors site de la dernière sauvegarde et compare son empreinte (SEC-11)')]
class VerifierSauvegarde extends Command
{
    public function handle(VerificationCopieDistante $verification): int
    {
        $sauvegarde = Sauvegarde::where('statut', Sauvegarde::REUSSIE)->latest('debut')->first();
        if ($sauvegarde === null) {
            $this->error('Aucune sauvegarde réussie à vérifier.');

            return self::FAILURE;
        }

        if (! $verification->verifier($sauvegarde)) {
            $this->error("Copie hors site de {$sauvegarde->fichier} absente ou différente de l’archive.");

            return self::FAILURE;
        }

        $this->info("Copie hors site de {$sauvegarde->fichier} vérifiée.");

        return self::SUCCESS;
    }
}

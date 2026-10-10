<?php

namespace App\Console\Commands;

use App\Exploitation\CreationSauvegarde;
use App\Exploitation\EchecSauvegarde;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('sauvegardes:creer')]
#[Description('Sauvegarde chiffrée de la base et des documents, avec copie hors site (SEC-11)')]
class CreerSauvegarde extends Command
{
    public function handle(CreationSauvegarde $creation): int
    {
        try {
            $sauvegarde = $creation->executer();
        } catch (EchecSauvegarde $echec) {
            $this->error($echec->getMessage());

            return self::FAILURE;
        }

        $this->info("Sauvegarde {$sauvegarde->fichier} chiffrée et copiée hors site.");

        return self::SUCCESS;
    }
}

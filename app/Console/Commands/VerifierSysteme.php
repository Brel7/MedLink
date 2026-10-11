<?php

namespace App\Console\Commands;

use App\Exploitation\ControlesSysteme;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('supervision:verifier')]
#[Description('Contrôles de supervision : base, file d’attente, planificateur, antivirus, disque, sauvegardes (SEC-09)')]
class VerifierSysteme extends Command
{
    public function handle(ControlesSysteme $controles): int
    {
        $resultats = $controles->executer();

        $this->table(['Contrôle', 'État', 'Détail'], collect($resultats)->map(fn (array $resultat, string $code) => [
            ControlesSysteme::LIBELLES[$code] ?? $code,
            strtoupper($resultat['statut']),
            $resultat['message'],
        ])->values()->all());

        return self::SUCCESS;
    }
}

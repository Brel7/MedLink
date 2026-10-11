<?php

namespace App\Console\Commands;

use App\Activation\ActivationCodeIssuer;
use App\Models\Patient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('medlink:activation-code {record_number : Numéro de dossier, ex. ML-000101}')]
#[Description("Émet un code d'activation pour un dossier patient (à remettre en clinique)")]
class IssueActivationCode extends Command
{
    public function handle(ActivationCodeIssuer $issuer): int
    {
        $recordNumber = Patient::normalizeRecordNumber((string) $this->argument('record_number'));
        $patient = Patient::where('record_number', $recordNumber)->first();

        if ($patient === null) {
            $this->error("Aucun dossier {$recordNumber}.");

            return self::FAILURE;
        }

        if ($patient->isActivated()) {
            $this->error("Le dossier {$recordNumber} est déjà rattaché à un compte.");

            return self::FAILURE;
        }

        if ($patient->identite_controlee_le === null) {
            $this->error("L'identité du dossier {$recordNumber} n'a pas été contrôlée sur pièce : enregistrez le contrôle depuis l'écran « Dossiers patients » avant d'émettre un code.");

            return self::FAILURE;
        }

        $code = $issuer->issue($patient);

        $this->info("Code d'activation pour {$recordNumber} : {$code}");
        $this->line('Valable '.config('medlink.activation.code_ttl_days').' jours, à usage unique. Il ne sera plus affiché.');

        return self::SUCCESS;
    }
}

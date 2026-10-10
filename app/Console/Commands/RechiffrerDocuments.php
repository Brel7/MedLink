<?php

namespace App\Console\Commands;

use App\Dossier\CoffreDocuments;
use App\Dossier\DocumentAltere;
use App\Dossier\StockageIndisponible;
use App\Models\Document;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('documents:rechiffrer')]
#[Description('Réécrit chaque fichier de document avec la clé courante MEDLINK_FILES_KEY (rotation de clé, SEC-02)')]
class RechiffrerDocuments extends Command
{
    /**
     * Les documents retirés sont traités aussi : ils restent dans le dossier. Un fichier altéré, ou qui
     * ne peut pas être réécrit, est signalé sans interrompre les suivants ; la commande échoue alors, pour
     * que l'ancienne clé soit gardée.
     */
    public function handle(CoffreDocuments $coffre): int
    {
        $rechiffres = 0;
        $erreurs = [];

        Document::query()->orderBy('id')->each(function (Document $document) use ($coffre, &$rechiffres, &$erreurs) {
            try {
                $coffre->rechiffrer($document);
                $rechiffres++;
            } catch (DocumentAltere|StockageIndisponible) {
                $erreurs[] = $document->id;
            }
        });

        $this->info("{$rechiffres} document(s) rechiffré(s).");

        if ($erreurs !== []) {
            $this->error('Fichiers absents, altérés ou impossibles à réécrire, non rechiffrés (documents '.implode(', ', $erreurs).') : gardez l’ancienne clé dans MEDLINK_FILES_PREVIOUS_KEYS.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

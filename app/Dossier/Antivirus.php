<?php

namespace App\Dossier;

/** Analyse antivirus d'un fichier avant stockage (PRA-06). */
interface Antivirus
{
    /**
     * @return string|null null si le fichier est sain, sinon le nom de la signature détectée
     *
     * @throws AntivirusIndisponible si l'analyse n'a pas pu avoir lieu : le fichier ne doit pas être stocké
     */
    public function analyser(string $contenu): ?string;

    /** Le service répond-il ? Utilisé par la supervision (SEC-09), sans analyser aucun fichier. */
    public function disponible(): bool;
}

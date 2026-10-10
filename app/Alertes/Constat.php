<?php

namespace App\Alertes;

use Carbon\CarbonImmutable;

/**
 * Ce qu'une règle a relevé. Le couple (règle, `cible`, `fenetreDebut`) identifie l'alerte : relever deux fois la même
 * chose dans la même fenêtre ne crée qu'une alerte. `details` ne contient que des chiffres et des motifs.
 */
final readonly class Constat
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $cible,
        public ?int $userId,
        public ?string $ip,
        public CarbonImmutable $fenetreDebut,
        public array $details,
    ) {}

    /**
     * Début de fenêtre arrondi au multiple de la durée de la fenêtre : toutes les analyses d'une même fenêtre
     * produisent le même début, ce qui rend le dédoublonnage stable.
     */
    public static function debutDeFenetre(CarbonImmutable $maintenant, int $fenetreMinutes): CarbonImmutable
    {
        $secondes = max(1, $fenetreMinutes) * 60;
        $debut = $maintenant->getTimestamp() - $secondes;

        return CarbonImmutable::createFromTimestampUTC($debut - ($debut % $secondes));
    }
}

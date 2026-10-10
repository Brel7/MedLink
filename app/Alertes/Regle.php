<?php

namespace App\Alertes;

use App\Models\RegleAlerte;
use Carbon\CarbonImmutable;

/** Règle de détection (DSI-03) : lit le journal d'audit sur sa fenêtre et rend les constats à relever. */
interface Regle
{
    /** Code de la règle, identique à celui de sa ligne `regles_alerte`. */
    public function code(): string;

    /**
     * @return list<Constat>
     */
    public function evaluer(RegleAlerte $regle, CarbonImmutable $maintenant): array;
}

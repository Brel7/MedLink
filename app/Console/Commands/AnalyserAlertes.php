<?php

namespace App\Console\Commands;

use App\Alertes\AnalyseurAlertes;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Analyse le journal d'audit et lève les alertes de sécurité (DSI-03) ; planifiée toutes les 5 minutes. */
class AnalyserAlertes extends Command
{
    protected $signature = 'alertes:analyser';

    protected $description = 'Analyse le journal d’audit et lève les alertes de sécurité';

    public function handle(AnalyseurAlertes $analyseur): int
    {
        $creees = $analyseur->analyser(CarbonImmutable::now());

        $this->info($creees.' '.($creees > 1 ? 'alertes levées' : 'alerte levée'));

        return self::SUCCESS;
    }
}

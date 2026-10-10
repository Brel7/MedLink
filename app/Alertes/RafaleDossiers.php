<?php

namespace App\Alertes;

use App\Models\RegleAlerte;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Consultations en rafale : un compte ouvre plus de `seuil` dossiers différents en `fenetre_minutes` (`dossier.viewed`). */
class RafaleDossiers implements Regle
{
    public function code(): string
    {
        return RegleAlerte::RAFALE_DOSSIERS;
    }

    public function evaluer(RegleAlerte $regle, CarbonImmutable $maintenant): array
    {
        $seuil = (int) $regle->seuil;
        $depuis = $maintenant->subMinutes($regle->fenetre_minutes)->utc();
        $debut = Constat::debutDeFenetre($maintenant, $regle->fenetre_minutes);

        // « Au-delà » du seuil : 21 dossiers différents pour un seuil de 20.
        $lignes = DB::table('audit_logs')
            ->selectRaw("user_id, count(distinct context->>'patient_id') as dossiers")
            ->where('action', 'dossier.viewed')
            ->whereNotNull('user_id')
            ->where('created_at', '>=', $depuis)
            ->where('created_at', '<=', $maintenant->utc())
            ->groupBy('user_id')
            ->havingRaw("count(distinct context->>'patient_id') > ?", [$seuil])
            ->get();

        return array_values($lignes->map(fn (object $ligne) => new Constat(
            cible: 'user:'.$ligne->user_id,
            userId: (int) $ligne->user_id,
            ip: null,
            fenetreDebut: $debut,
            details: ['dossiers_distincts' => (int) $ligne->dossiers, 'seuil' => $seuil, 'fenetre_minutes' => $regle->fenetre_minutes],
        ))->all());
    }
}

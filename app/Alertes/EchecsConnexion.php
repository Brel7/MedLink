<?php

namespace App\Alertes;

use App\Models\AuditLog;
use App\Models\RegleAlerte;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Échecs répétés : `seuil` échecs de connexion ou plus depuis une même adresse IP en `fenetre_minutes`
 * (`auth.login_failed`), ou tout verrouillage de compte (`auth.locked`).
 */
class EchecsConnexion implements Regle
{
    public function code(): string
    {
        return RegleAlerte::ECHECS_CONNEXION;
    }

    public function evaluer(RegleAlerte $regle, CarbonImmutable $maintenant): array
    {
        $seuil = (int) $regle->seuil;
        $depuis = $maintenant->subMinutes($regle->fenetre_minutes)->utc();
        $debut = Constat::debutDeFenetre($maintenant, $regle->fenetre_minutes);
        $constats = [];

        $parAdresse = DB::table('audit_logs')
            ->selectRaw('ip, count(*) as echecs')
            ->where('action', 'auth.login_failed')
            ->whereNotNull('ip')
            ->where('created_at', '>=', $depuis)
            ->where('created_at', '<=', $maintenant->utc())
            ->groupBy('ip')
            ->havingRaw('count(*) >= ?', [$seuil])
            ->get();

        foreach ($parAdresse as $ligne) {
            $constats[] = new Constat(
                cible: 'ip:'.$ligne->ip,
                userId: null,
                ip: (string) $ligne->ip,
                fenetreDebut: $debut,
                details: ['echecs' => (int) $ligne->echecs, 'seuil' => $seuil, 'fenetre_minutes' => $regle->fenetre_minutes],
            );
        }

        // Un verrouillage est relevé une fois : sa date exacte (à la seconde) sert de début de fenêtre.
        $verrouillages = AuditLog::query()
            ->where('action', 'auth.locked')
            ->where('created_at', '>=', $depuis)
            ->where('created_at', '<=', $maintenant->utc())
            ->orderBy('id')
            ->get();

        foreach ($verrouillages as $verrouillage) {
            $compte = $verrouillage->subject_id !== null && ctype_digit($verrouillage->subject_id) ? (int) $verrouillage->subject_id : null;

            $constats[] = new Constat(
                cible: 'verrouillage:'.($compte ?? 'inconnu'),
                userId: $compte,
                ip: $verrouillage->ip,
                fenetreDebut: CarbonImmutable::createFromTimestampUTC($verrouillage->created_at->getTimestamp()),
                details: ['verrouillage' => true],
            );
        }

        return $constats;
    }
}

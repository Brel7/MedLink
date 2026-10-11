<?php

namespace App\Alertes;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\RegleAlerte;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Connexion inhabituelle : connexion réussie (`auth.login`) d'un compte du personnel hors de la plage horaire
 * (heure de Tunis, la plage peut traverser minuit) ou depuis une adresse IP absente de ses connexions des
 * `historique_jours` derniers jours. Plage et historique sont réglés par le DSI (`parametres` de la règle).
 * Les patients ne sont jamais concernés.
 *
 * Un compte sans aucune connexion antérieure n'a pas d'habitudes à comparer : seule l'heure est jugée,
 * sinon chaque nouveau compte déclencherait une alerte à sa première connexion.
 * La « fenêtre » de la règle est la période relue à chaque analyse (le dédoublonnage évite les doublons).
 */
class ConnexionInhabituelle implements Regle
{
    public function code(): string
    {
        return RegleAlerte::CONNEXION_INHABITUELLE;
    }

    public function evaluer(RegleAlerte $regle, CarbonImmutable $maintenant): array
    {
        $parametres = $regle->parametresConnexion();
        $debut = self::minutes($parametres['debut']);
        $fin = self::minutes($parametres['fin']);
        $historique = $parametres['historique_jours'];
        $fuseau = (string) config('medlink.agenda.timezone');

        $connexions = AuditLog::query()
            ->where('action', 'auth.login')
            ->whereNotNull('user_id')
            ->where('created_at', '>=', $maintenant->subMinutes($regle->fenetre_minutes)->utc())
            ->where('created_at', '<=', $maintenant->utc())
            ->whereHas('user', fn (Builder $q) => $q->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', Role::Patient->value)))
            ->orderBy('id')
            ->get();

        $constats = [];

        foreach ($connexions as $connexion) {
            $motifs = [];
            $heure = CarbonImmutable::createFromTimestampUTC($connexion->created_at->getTimestamp())->setTimezone($fuseau);

            if (! self::dansLaPlage($heure->hour * 60 + $heure->minute, $debut, $fin)) {
                $motifs[] = 'heure';
            }

            if ($this->adresseInconnue($connexion, $historique)) {
                $motifs[] = 'ip';
            }

            if ($motifs === []) {
                continue;
            }

            $constats[] = new Constat(
                cible: 'user:'.$connexion->user_id.':connexion:'.$connexion->id,
                userId: (int) $connexion->user_id,
                ip: $connexion->ip,
                fenetreDebut: CarbonImmutable::createFromTimestampUTC($connexion->created_at->getTimestamp()),
                details: ['motifs' => $motifs, 'heure_locale' => $heure->format('H:i'), 'historique_jours' => $historique],
            );
        }

        return $constats;
    }

    /**
     * Plage [début, fin[ en minutes depuis minuit ; si la fin précède le début, la plage traverse minuit.
     * Début et fin égaux : toute la journée (aucune heure n'est inhabituelle, seule l'adresse IP est jugée).
     */
    private static function dansLaPlage(int $minute, int $debut, int $fin): bool
    {
        if ($debut === $fin) {
            return true;
        }

        if ($debut < $fin) {
            return $minute >= $debut && $minute < $fin;
        }

        return $minute >= $debut || $minute < $fin;
    }

    private static function minutes(string $heure): int
    {
        [$h, $m] = array_map('intval', explode(':', $heure.':0'));

        return $h * 60 + $m;
    }

    /** Adresse absente des connexions antérieures du compte sur la période d'historique (si le compte s'est déjà connecté). */
    private function adresseInconnue(AuditLog $connexion, int $historique): bool
    {
        $anterieures = AuditLog::query()
            ->where('action', 'auth.login')
            ->where('user_id', $connexion->user_id)
            ->where('created_at', '<', $connexion->created_at);

        // Sans adresse enregistrée, rien à comparer.
        if ($connexion->ip === null || ! (clone $anterieures)->exists()) {
            return false;
        }

        return ! $anterieures
            ->where('created_at', '>=', $connexion->created_at->copy()->subDays($historique))
            ->where('ip', $connexion->ip)
            ->exists();
    }
}

<?php

namespace App\Alertes;

use App\Models\Alerte;
use App\Models\RegleAlerte;
use App\Models\User;

/**
 * Description d'une alerte en phrases : compte ou adresse concernés, chiffres, motifs. Sert à l'email et à l'écran
 * des alertes. Aucune donnée médicale, aucun nom de patient ni numéro de dossier n'y figure.
 */
final class ResumeAlerte
{
    /** @return list<string> */
    public static function lignes(Alerte $alerte): array
    {
        $details = $alerte->details;
        $lignes = [];

        $compte = $alerte->user_id !== null ? User::query()->whereKey($alerte->user_id)->value('email') : null;
        if (is_string($compte)) {
            $lignes[] = 'Compte concerné : '.$compte;
        }
        if ($alerte->ip !== null) {
            $lignes[] = 'Adresse IP : '.$alerte->ip;
        }

        $fenetre = (int) ($details['fenetre_minutes'] ?? 0);
        $seuil = (int) ($details['seuil'] ?? 0);

        return [...$lignes, ...match ($alerte->regle_code) {
            RegleAlerte::RAFALE_DOSSIERS => [
                (int) ($details['dossiers_distincts'] ?? 0).' dossiers différents consultés en '.$fenetre.' minutes (seuil : '.$seuil.').',
            ],
            RegleAlerte::ECHECS_CONNEXION => ($details['verrouillage'] ?? false)
                ? ['Un compte a été verrouillé après des échecs de connexion.']
                : [(int) ($details['echecs'] ?? 0).' échecs de connexion en '.$fenetre.' minutes (seuil : '.$seuil.').'],
            RegleAlerte::CONNEXION_INHABITUELLE => [self::motifs($details)],
            default => [],
        }];
    }

    /** @param  array<string, mixed>  $details */
    private static function motifs(array $details): string
    {
        $motifs = is_array($details['motifs'] ?? null) ? $details['motifs'] : [];
        $texte = [];

        if (in_array('heure', $motifs, true)) {
            $texte[] = 'connexion à '.(string) ($details['heure_locale'] ?? '').', hors de la plage habituelle';
        }
        if (in_array('ip', $motifs, true)) {
            $texte[] = 'adresse IP absente des connexions des '.(int) ($details['historique_jours'] ?? 0).' derniers jours';
        }

        return 'Motif : '.implode(' ; ', $texte).'.';
    }
}

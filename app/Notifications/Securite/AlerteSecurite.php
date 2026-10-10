<?php

namespace App\Notifications\Securite;

use App\Models\Alerte;
use App\Models\RegleAlerte;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte de sécurité adressée aux DSI actifs (DSI-03). Le message donne la règle, l'heure, les chiffres et le compte
 * ou l'adresse concernés ; il ne contient jamais de donnée médicale, de nom de patient ni de numéro de dossier.
 */
class AlerteSecurite extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly Alerte $alerte) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $alerte = $this->alerte;
        $libelle = RegleAlerte::libelleDuCode($alerte->regle_code);
        $fuseau = (string) config('medlink.agenda.timezone');
        $detecteeLe = $alerte->detectee_le->copy()->setTimezone($fuseau)->format('d/m/Y à H:i');

        $message = (new MailMessage)
            ->subject('Alerte de sécurité MedLink : '.$libelle)
            ->greeting('Bonjour,')
            ->line('Une alerte de sécurité a été relevée le '.$detecteeLe.' (heure de Tunis) : '.$libelle.'.');

        foreach ($this->constats($alerte) as $ligne) {
            $message->line($ligne);
        }

        return $message
            ->action('Voir les alertes', url('/dsi/alertes'))
            ->line('Ce message ne contient aucune donnée médicale.')
            ->salutation('L’équipe MedLink');
    }

    /**
     * Chiffres et identifiants techniques de l'alerte, sans donnée médicale.
     *
     * @return list<string>
     */
    private function constats(Alerte $alerte): array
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
        $lignes = [...$lignes, ...match ($alerte->regle_code) {
            RegleAlerte::RAFALE_DOSSIERS => [
                (int) ($details['dossiers_distincts'] ?? 0).' dossiers différents consultés en '.$fenetre.' minutes (seuil : '.(int) ($details['seuil'] ?? 0).').',
            ],
            RegleAlerte::ECHECS_CONNEXION => ($details['verrouillage'] ?? false)
                ? ['Un compte a été verrouillé après des échecs de connexion.']
                : [(int) ($details['echecs'] ?? 0).' échecs de connexion en '.$fenetre.' minutes (seuil : '.(int) ($details['seuil'] ?? 0).').'],
            RegleAlerte::CONNEXION_INHABITUELLE => [self::motifs($details)],
            default => [],
        }];

        return $lignes;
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

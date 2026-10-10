<?php

namespace App\Notifications\Securite;

use App\Alertes\ResumeAlerte;
use App\Models\Alerte;
use App\Models\RegleAlerte;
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

        foreach (ResumeAlerte::lignes($alerte) as $ligne) {
            $message->line($ligne);
        }

        return $message
            ->action('Voir les alertes', url('/dsi/alertes'))
            ->line('Ce message ne contient aucune donnée médicale.')
            ->salutation('L’équipe MedLink');
    }
}

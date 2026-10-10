<?php

namespace App\Notifications\Securite;

use App\Exploitation\ControlesSysteme;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Changement d'état d'un contrôle de supervision (SEC-09), envoyé aux DSI actifs. Envoi immédiat, sans file
 * d'attente : l'alerte « file d'attente arrêtée » ne peut pas dépendre de la file d'attente.
 */
class ControleSystemeChange extends Notification
{
    public function __construct(
        public readonly string $code,
        public readonly string $statut,
        public readonly string $message,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $libelle = ControlesSysteme::LIBELLES[$this->code] ?? $this->code;
        $enEchec = $this->statut === ControlesSysteme::KO;

        return (new MailMessage)
            ->subject($enEchec ? "MedLink : contrôle « {$libelle} » en échec" : "MedLink : contrôle « {$libelle} » rétabli")
            ->greeting('Bonjour,')
            ->line($enEchec ? "Le contrôle « {$libelle} » est passé en échec." : "Le contrôle « {$libelle} » est de nouveau au vert.")
            ->line($this->message)
            ->action('Ouvrir l’état du système', route('dsi.etat-systeme.index'))
            ->line('Vous ne recevrez pas d’autre email pour ce contrôle tant que son état ne change pas.')
            ->salutation('L’équipe MedLink');
    }
}

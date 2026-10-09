<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Lien de confirmation envoyé à la nouvelle adresse (PAT-10). Aucune donnée médicale. */
class ConfirmNewEmailNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirmez votre nouvelle adresse email MedLink')
            ->greeting('Bonjour,')
            ->line('Vous avez demandé à utiliser cette adresse pour votre compte MedLink.')
            ->action('Confirmer cette adresse', $this->url)
            ->line('Ce lien expire dans 60 minutes. Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.')
            ->salutation('L’équipe MedLink');
    }
}

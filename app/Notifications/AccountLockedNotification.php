<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Prévient l'utilisateur d'un verrouillage temporaire. Aucune donnée médicale (RG-08). */
class AccountLockedNotification extends Notification implements ShouldQueue
{
    use Queueable;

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
            ->subject('Votre compte MedLink est temporairement verrouillé')
            ->greeting('Bonjour,')
            ->line('Votre compte MedLink a été temporairement verrouillé suite à plusieurs tentatives de connexion échouées.')
            ->line('Il sera de nouveau accessible dans '.config('medlink.lockout.minutes').' minutes.')
            ->line('Si ce n’est pas vous, nous vous recommandons de réinitialiser votre mot de passe.')
            ->action('Réinitialiser mon mot de passe', route('password.request'))
            ->salutation('L’équipe MedLink');
    }
}

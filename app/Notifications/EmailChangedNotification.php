<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Avertit l'ancienne adresse qu'un changement a eu lieu (détection d'une prise de contrôle). */
class EmailChangedNotification extends Notification implements ShouldQueue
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
            ->subject('L’adresse email de votre compte MedLink a changé')
            ->greeting('Bonjour,')
            ->line('L’adresse email associée à votre compte MedLink vient d’être modifiée.')
            ->line('Si vous n’êtes pas à l’origine de ce changement, contactez immédiatement votre clinique.')
            ->salutation('L’équipe MedLink');
    }
}

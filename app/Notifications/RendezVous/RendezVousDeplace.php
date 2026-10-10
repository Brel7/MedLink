<?php

namespace App\Notifications\RendezVous;

use App\Models\RendezVous;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Un seul email lors d'un report : l'ancienne date et la nouvelle, sans donnée médicale (RG-08). */
class RendezVousDeplace extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly RendezVous $nouveau, public readonly RendezVous $ancien) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MessageRendezVous::mail(
            'Votre rendez-vous MedLink a été déplacé',
            $this->nouveau,
            [
                'Votre rendez-vous prévu '.MessageRendezVous::ligne($this->ancien).' a été déplacé.',
                'Nouveau rendez-vous :',
            ],
            'Voir mes rendez-vous',
            route('patient.rendez-vous.index'),
        );
    }
}

<?php

namespace App\Notifications\RendezVous;

use App\Models\RendezVous;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Confirmation de réservation au patient (PAT-05), sans donnée médicale (RG-08). */
class RendezVousConfirme extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly RendezVous $rdv) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MessageRendezVous::mail(
            'Votre rendez-vous MedLink est confirmé',
            $this->rdv,
            ['Votre rendez-vous est confirmé.'],
            'Voir mes rendez-vous',
            route('patient.rendez-vous.index'),
        );
    }
}

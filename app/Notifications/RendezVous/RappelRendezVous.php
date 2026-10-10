<?php

namespace App\Notifications\RendezVous;

use App\Enums\StatutRendezVous;
use App\Models\RendezVous;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Rappel au patient 24 h avant le rendez-vous (PAT-09, RG-04), sans donnée médicale (RG-08). */
class RappelRendezVous extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly RendezVous $rdv) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** File d'attente en retard : un rendez-vous annulé ou déplacé entre-temps ne reçoit pas de rappel. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->rdv->fresh()?->statut === StatutRendezVous::Confirme;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $timezone = (string) config('medlink.agenda.timezone');
        // Rappels réactivés le jour même : le rendez-vous est aujourd'hui, pas demain.
        $jour = $this->rdv->debut->setTimezone($timezone)->isSameDay(CarbonImmutable::now($timezone))
            ? 'd’aujourd’hui'
            : 'de demain';

        return MessageRendezVous::mail(
            "Rappel : votre rendez-vous MedLink {$jour}",
            $this->rdv,
            [
                'Nous vous rappelons votre rendez-vous.',
                'Un empêchement ? Contactez la clinique pour l’annuler ou le déplacer.',
            ],
            'Voir mes rendez-vous',
            route('patient.rendez-vous.index'),
        );
    }
}

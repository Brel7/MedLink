<?php

namespace App\Notifications\RendezVous;

use App\Enums\Role;
use App\Models\RendezVous;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte au praticien quand un rendez-vous de son agenda est annulé (PRA-07) : dans le portail, et par
 * email si c'est le patient qui annule. L'email ne nomme pas le patient (RG-08) ; le portail, si.
 */
class AlerteAnnulation extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly RendezVous $rdv, public readonly Role $par) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->par === Role::Patient ? ['mail', 'database'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return MessageRendezVous::mail(
            'Un rendez-vous de votre agenda a été annulé',
            $this->rdv,
            ['Un patient a annulé son rendez-vous : le créneau est de nouveau libre.'],
            'Voir mon agenda',
            route('praticien.agenda'),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $patient = $this->rdv->patient;
        $auteur = $this->par === Role::Patient ? 'a annulé son rendez-vous' : 'a vu son rendez-vous annulé par le standard';

        return [
            'type' => 'rendez-vous.annule',
            'rendezVousId' => $this->rdv->id,
            'debut' => $this->rdv->debut->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String(),
            'message' => "{$patient->first_name} {$patient->last_name} {$auteur} ".MessageRendezVous::ligne($this->rdv).'.',
        ];
    }
}

<?php

namespace App\Notifications\RendezVous;

use App\Models\RendezVous;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Alerte dans le portail : le standard a réservé un rendez-vous dans l'agenda du praticien (ADM-07). */
class RendezVousParLeStandard extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly RendezVous $rdv) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $patient = $this->rdv->patient;

        return [
            'type' => 'rendez-vous.standard',
            'rendezVousId' => $this->rdv->id,
            'debut' => $this->rdv->debut->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String(),
            'message' => "Le standard a pris un rendez-vous pour {$patient->first_name} {$patient->last_name} ".MessageRendezVous::ligne($this->rdv).'.',
        ];
    }
}

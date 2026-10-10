<?php

namespace App\Notifications\RendezVous;

use App\Enums\Role;
use App\Models\RendezVous;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Annulation par le praticien ou par la clinique, envoyée au patient. Quand le praticien annule, l'email
 * propose ses prochains créneaux libres (PRA-08) : date, heure et clinique seulement (RG-08).
 */
class RendezVousAnnule extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @param  list<string>  $propositions  Créneaux déjà mis en forme par MessageRendezVous::creneau().
     */
    public function __construct(
        public readonly RendezVous $rdv,
        public readonly Role $par,
        public readonly array $propositions = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $lignes = [$this->par === Role::Praticien
            ? 'Votre praticien a dû annuler votre rendez-vous. Nous vous prions de nous en excuser.'
            : 'La clinique a annulé votre rendez-vous.'];

        if ($this->propositions !== []) {
            $lignes[] = 'Prochains créneaux disponibles avec le même praticien :';
            foreach ($this->propositions as $proposition) {
                $lignes[] = "- {$proposition}";
            }
        }

        $lignes[] = 'Rendez-vous annulé :';

        return MessageRendezVous::mail(
            'Votre rendez-vous MedLink a été annulé',
            $this->rdv,
            $lignes,
            'Choisir un nouveau créneau',
            route('patient.rendez-vous.create', $this->par === Role::Praticien ? ['praticien' => $this->rdv->praticien_id] : []),
        );
    }
}

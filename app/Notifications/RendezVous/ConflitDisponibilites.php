<?php

namespace App\Notifications\RendezVous;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Alerte dans le portail : des rendez-vous confirmés sont sortis des disponibilités du praticien (PRA-03). */
class ConflitDisponibilites extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $nombre) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'rendez-vous.conflit',
            'nombre' => $this->nombre,
            'message' => $this->nombre === 1
                ? '1 rendez-vous confirmé est désormais hors de vos disponibilités. Consultez votre agenda pour le déplacer ou l’annuler.'
                : "{$this->nombre} rendez-vous confirmés sont désormais hors de vos disponibilités. Consultez votre agenda pour les déplacer ou les annuler.",
        ];
    }
}

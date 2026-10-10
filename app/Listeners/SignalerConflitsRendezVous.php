<?php

namespace App\Listeners;

use App\Events\DisponibilitesModifiees;
use App\Models\Praticien;
use App\Notifications\RendezVous\ConflitDisponibilites;
use App\RendezVous\ConflictDetector;

/** PRA-03 : après chaque changement de disponibilités, le praticien est alerté des rendez-vous qui n'y tiennent plus. */
class SignalerConflitsRendezVous
{
    public function __construct(private readonly ConflictDetector $detector) {}

    public function handle(DisponibilitesModifiees $event): void
    {
        $praticien = Praticien::with('user')->find($event->praticienId);

        if ($praticien === null) {
            return;
        }

        $conflits = $this->detector->pour($praticien);

        if ($conflits->isNotEmpty()) {
            $praticien->user->notify(new ConflitDisponibilites($conflits->count()));
        }
    }
}

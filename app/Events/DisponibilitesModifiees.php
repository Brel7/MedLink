<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Les disponibilités d'un praticien ont changé : semaine type, absences, fermeture d'une de ses
 * cliniques, clinique ou spécialité désactivée, durée de consultation, fiche praticien. Écouté par
 * SignalerConflitsRendezVous, qui alerte le praticien si un rendez-vous confirmé n'y tient plus (PRA-03).
 */
class DisponibilitesModifiees
{
    use Dispatchable;

    public function __construct(public readonly int $praticienId) {}
}

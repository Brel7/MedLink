<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Les disponibilités d'un praticien ont changé (semaine type ou absences). Sans écouteur pour
 * l'instant : le sous-projet 3 s'y branchera pour alerter quand un rendez-vous confirmé est touché.
 */
class DisponibilitesModifiees
{
    use Dispatchable;

    public function __construct(public readonly int $praticienId) {}
}

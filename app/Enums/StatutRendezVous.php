<?php

namespace App\Enums;

enum StatutRendezVous: string
{
    case Confirme = 'confirme';
    case Annule = 'annule';
    case NonHonore = 'non_honore';

    public function label(): string
    {
        return match ($this) {
            self::Confirme => 'Confirmé',
            self::Annule => 'Annulé',
            self::NonHonore => 'Non honoré',
        };
    }
}

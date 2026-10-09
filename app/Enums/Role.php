<?php

namespace App\Enums;

enum Role: string
{
    case Patient = 'patient';
    case Praticien = 'praticien';
    case Administratif = 'administratif';
    case Dsi = 'dsi';

    public function label(): string
    {
        return match ($this) {
            self::Patient => 'Patient',
            self::Praticien => 'Praticien',
            self::Administratif => 'Personnel administratif',
            self::Dsi => 'Administrateur (DSI)',
        };
    }

    /** MFA obligatoire pour tout le personnel (PRA-01, ADM-01, DSI). */
    public function requiresMfa(): bool
    {
        return $this !== self::Patient;
    }

    public function homeRoute(): string
    {
        return $this->value.'.dashboard';
    }
}

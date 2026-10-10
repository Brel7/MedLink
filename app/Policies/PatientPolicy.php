<?php

namespace App\Policies;

use App\Dossier\RelationTherapeutique;
use App\Models\Patient;
use App\Models\User;

/**
 * Accès au dossier patient (SEC-01, refus par défaut). Le personnel administratif et le DSI n'y ont
 * jamais accès ; un praticien n'ouvre que le dossier d'un patient qu'il soigne (PRA-04).
 */
class PatientPolicy
{
    public function __construct(private readonly RelationTherapeutique $relation) {}

    public function view(User $user, Patient $patient): bool
    {
        return $patient->user_id !== null && $patient->user_id === $user->id;
    }

    public function ouvrirDossier(User $user, Patient $patient): bool
    {
        $fiche = $user->praticien;

        return $fiche !== null
            && $user->can('dossier.access-own')
            && $this->relation->existe($fiche, $patient);
    }
}

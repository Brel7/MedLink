<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

/**
 * Accès au dossier patient (SEC-01, refus par défaut). Le personnel administratif et le DSI n'y ont
 * jamais accès ; la relation thérapeutique des praticiens sera ajoutée au sous-projet 4.
 */
class PatientPolicy
{
    public function view(User $user, Patient $patient): bool
    {
        return $patient->user_id !== null && $patient->user_id === $user->id;
    }
}

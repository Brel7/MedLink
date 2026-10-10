<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\RendezVous;
use App\Models\User;

/**
 * Accès par objet aux rendez-vous (protection IDOR) : le patient sur son dossier, le praticien sur sa
 * fiche, l'administratif sur tous (sans le motif, filtré à l'affichage).
 */
class RendezVousPolicy
{
    public function view(User $user, RendezVous $rdv): bool
    {
        return match ($user->primaryRole()) {
            Role::Patient => $user->patient !== null && $user->patient->id === $rdv->patient_id,
            Role::Praticien => $user->praticien !== null && $user->praticien->id === $rdv->praticien_id,
            Role::Administratif => true,
            default => false,
        };
    }

    /** Annuler, déplacer, marquer non honoré : mêmes périmètres que la lecture. */
    public function update(User $user, RendezVous $rdv): bool
    {
        return $this->view($user, $rdv);
    }
}

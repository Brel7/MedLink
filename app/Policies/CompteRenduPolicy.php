<?php

namespace App\Policies;

use App\Dossier\RelationTherapeutique;
use App\Models\CompteRendu;
use App\Models\User;

/**
 * Comptes-rendus (PRA-05, RG-10) : tout praticien en relation avec le patient lit la dernière version ;
 * seul l'auteur, toujours en relation, ajoute une version et consulte l'historique.
 */
class CompteRenduPolicy
{
    public function __construct(private readonly RelationTherapeutique $relation) {}

    public function view(User $user, CompteRendu $compteRendu): bool
    {
        $fiche = $user->praticien;

        return $fiche !== null
            && $user->can('dossier.access-own')
            && $this->relation->existe($fiche, $compteRendu->patient);
    }

    public function update(User $user, CompteRendu $compteRendu): bool
    {
        return $this->view($user, $compteRendu) && $compteRendu->praticien_id === $user->praticien?->id;
    }

    public function viewVersions(User $user, CompteRendu $compteRendu): bool
    {
        return $this->update($user, $compteRendu);
    }
}

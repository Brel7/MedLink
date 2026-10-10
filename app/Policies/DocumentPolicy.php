<?php

namespace App\Policies;

use App\Dossier\RelationTherapeutique;
use App\Models\Document;
use App\Models\User;

/**
 * Documents du dossier (PRA-06) : tout praticien en relation avec le patient les consulte ; seul
 * l'auteur, toujours en relation, publie un document déposé ou retire un document publié.
 */
class DocumentPolicy
{
    public function __construct(private readonly RelationTherapeutique $relation) {}

    public function view(User $user, Document $document): bool
    {
        $fiche = $user->praticien;

        return $fiche !== null
            && $user->can('dossier.access-own')
            && $this->relation->existe($fiche, $document->patient);
    }

    public function publish(User $user, Document $document): bool
    {
        return $this->auteur($user, $document) && $document->publie_le === null;
    }

    public function withdraw(User $user, Document $document): bool
    {
        return $this->auteur($user, $document) && $document->estPublie();
    }

    private function auteur(User $user, Document $document): bool
    {
        return $this->view($user, $document) && $document->praticien_id === $user->praticien?->id;
    }
}

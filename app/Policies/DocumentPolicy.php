<?php

namespace App\Policies;

use App\Dossier\RelationTherapeutique;
use App\Models\Document;
use App\Models\User;

/**
 * Documents du dossier (PRA-06) : tout praticien en relation avec le patient les consulte ; seul
 * l'auteur, toujours en relation, publie un document déposé. Tout praticien en relation retire un
 * document publié (SP5 R16) : une erreur se corrige même en l'absence de l'auteur, et le journal dit qui.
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
        return $this->view($user, $document) && $document->estPublie();
    }

    private function auteur(User $user, Document $document): bool
    {
        return $this->view($user, $document) && $document->praticien_id === $user->praticien?->id;
    }
}

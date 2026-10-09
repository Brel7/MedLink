<?php

namespace App\Policies;

use App\Models\Fermeture;
use App\Models\User;

class FermeturePolicy
{
    /** Une fermeture passée fait partie de l'historique : elle ne se supprime plus. */
    public function delete(User $user, Fermeture $fermeture): bool
    {
        return $user->can('referentiel.manage') && ! $fermeture->date->isBefore(today());
    }
}

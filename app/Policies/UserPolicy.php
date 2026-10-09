<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /** Un utilisateur ne modifie que son propre compte (la gestion des comptes arrive au sous-projet 5). */
    public function update(User $user, User $model): bool
    {
        return $user->is($model);
    }
}

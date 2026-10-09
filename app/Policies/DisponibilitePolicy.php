<?php

namespace App\Policies;

use App\Models\Disponibilite;
use App\Models\User;

/** Un praticien ne touche qu'à ses propres plages (protection IDOR). */
class DisponibilitePolicy
{
    public function update(User $user, Disponibilite $disponibilite): bool
    {
        return $user->praticien !== null && $user->praticien->id === $disponibilite->praticien_id;
    }

    public function delete(User $user, Disponibilite $disponibilite): bool
    {
        return $this->update($user, $disponibilite);
    }
}

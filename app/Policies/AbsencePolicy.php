<?php

namespace App\Policies;

use App\Models\Absence;
use App\Models\User;

/** Un praticien ne supprime que ses propres absences (protection IDOR). */
class AbsencePolicy
{
    public function delete(User $user, Absence $absence): bool
    {
        return $user->praticien !== null && $user->praticien->id === $absence->praticien_id;
    }
}

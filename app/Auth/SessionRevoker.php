<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Révocation des sessions serveur d'un utilisateur (SEC-05) : réinitialisation ou changement
 * de mot de passe, désactivation du compte. Repose sur le pilote de session « database ».
 */
class SessionRevoker
{
    /** Renvoie le nombre de sessions supprimées. */
    public function revokeAll(User $user, ?string $exceptSessionId = null): int
    {
        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}

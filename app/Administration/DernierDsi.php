<?php

namespace App\Administration;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Garde-fou (spec SP5 R3) : le dernier DSI actif ne peut être ni désactivé ni privé de son rôle,
 * sinon plus personne ne pourrait administrer les rôles et le MFA.
 *
 * Toutes les actions qui peuvent retirer un DSI actif (retrait ou remplacement du rôle, désactivation)
 * prennent d'abord un même verrou consultatif, tenu jusqu'à la fin de leur transaction : elles passent donc
 * l'une après l'autre. Verrouiller des lignes `users` ne suffisait pas : le retrait d'un rôle ne modifie que
 * `model_has_roles`, et une action qui attendait le verrou d'une ligne la retrouvait sans réévaluer les rôles.
 */
final class DernierDsi
{
    private const VERROU = "select pg_advisory_xact_lock(hashtext('medlink.dernier_dsi'))";

    /** Prend le verrou commun, à appeler au début de la transaction de l'action. */
    public static function verrouiller(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Le verrou du dernier DSI se prend dans une transaction.');
        }

        DB::statement(self::VERROU);
    }

    /** Refuse de retirer le dernier DSI actif. Prend le verrou commun s'il ne l'est pas déjà. */
    public static function proteger(User $cible): void
    {
        self::verrouiller();

        // Instruction lancée après l'obtention du verrou : en READ COMMITTED, elle voit ce qu'a validé l'action précédente.
        $actifs = User::role(Role::Dsi->value)
            ->where('status', UserStatus::Active)
            ->pluck('users.id');

        if ($actifs->contains($cible->id) && $actifs->count() <= 1) {
            throw new AuthorizationException('Le dernier administrateur (DSI) actif doit le rester.');
        }
    }
}

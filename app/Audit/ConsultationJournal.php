<?php

namespace App\Audit;

use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Requête filtrée du journal d'audit (DSI-02). Lecture seule : rien ici n'écrit dans `audit_logs`.
 */
class ConsultationJournal
{
    public const PAR_PAGE = 50;

    /**
     * @param  array{email?: string, dossier?: string, action?: string, resultat?: string, du?: string, au?: string}  $filtres
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function rechercher(array $filtres): LengthAwarePaginator
    {
        $fuseau = (string) config('medlink.agenda.timezone');
        $requete = AuditLog::query()->with('user:id,email');

        if (isset($filtres['email'])) {
            $this->filtrerParEmail($requete, $filtres['email']);
        }

        if (isset($filtres['dossier'])) {
            $this->filtrerParDossier($requete, $filtres['dossier']);
        }

        if (isset($filtres['action'])) {
            $requete->whereIn('action', LibellesActions::actionsDuFiltre($filtres['action']));
        }

        if (isset($filtres['resultat'])) {
            $requete->where('result', $filtres['resultat']);
        }

        // Jours de Tunis, fin incluse ; la base est en UTC.
        if (isset($filtres['du'])) {
            $requete->where('created_at', '>=', CarbonImmutable::parse($filtres['du'], $fuseau)->startOfDay()->utc());
        }

        if (isset($filtres['au'])) {
            $requete->where('created_at', '<=', CarbonImmutable::parse($filtres['au'], $fuseau)->endOfDay()->utc());
        }

        return $requete->orderByDesc('id')->paginate(self::PAR_PAGE)->withQueryString();
    }

    /**
     * Les comptes dont l'email contient la saisie, comme auteur de la ligne ou comme sujet : un échec de connexion
     * ou un verrouillage n'a pas d'auteur, et un rôle attribué ou un MFA réinitialisé a pour auteur l'administratif
     * ou le DSI ; dans ces lignes, c'est le compte visé qui est le sujet. `subject_id` est une chaîne : l'identifiant
     * du compte y est comparé en texte.
     *
     * @param  Builder<AuditLog>  $requete
     */
    private function filtrerParEmail(Builder $requete, string $email): void
    {
        $comptes = fn () => User::query()->where('email', 'ilike', '%'.addcslashes($email, '%_\\').'%');

        $requete->where(fn (Builder $q) => $q
            ->whereIn('user_id', $comptes()->select('id'))
            ->orWhere(fn (Builder $sujet) => $sujet
                ->where('subject_type', (new User)->getMorphClass())
                ->whereIn('subject_id', $comptes()->selectRaw('id::text'))));
    }

    /**
     * Le numéro de dossier devient l'identifiant du patient, cherché comme sujet de la ligne ou dans son contexte.
     * `subject_id` est une chaîne et `context` du jsonb : les comparaisons se font sur du texte. Un numéro inconnu
     * ne donne aucune ligne (et pas une erreur : un filtre n'est pas une ressource).
     *
     * @param  Builder<AuditLog>  $requete
     */
    private function filtrerParDossier(Builder $requete, string $numero): void
    {
        $id = Patient::query()->where('record_number', mb_strtoupper(trim($numero)))->value('id');

        if ($id === null) {
            $requete->whereRaw('false');

            return;
        }

        $id = (string) $id;
        $requete->where(fn (Builder $q) => $q
            ->where(fn (Builder $sujet) => $sujet->where('subject_type', (new Patient)->getMorphClass())->where('subject_id', $id))
            ->orWhereRaw("(context->>'patient_id') = ?", [$id]));
    }
}

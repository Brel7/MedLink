<?php

namespace App\Http\Controllers\Dsi;

use App\Alertes\ResumeAlerte;
use App\Audit\ModelChanges;
use App\Http\Controllers\Controller;
use App\Http\Requests\Alertes\RegleAlerteRequest;
use App\Models\Alerte;
use App\Models\RegleAlerte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Alertes de sécurité (DSI-03) : liste, traitement avec note, réglage des seuils après ré-authentification TOTP. */
class AlerteController extends Controller
{
    public function index(Request $request): Response
    {
        $aTraiter = $request->boolean('a_traiter');

        $alertes = Alerte::query()
            ->with(['user:id,email', 'traiteePar:id,email'])
            ->when($aTraiter, fn ($query) => $query->aTraiter())
            // À traiter d'abord, puis les plus récentes.
            ->orderByRaw('traitee_le is not null')
            ->orderByDesc('detectee_le')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Alerte $alerte) => [
                'id' => $alerte->id,
                'regle' => $alerte->regle_code,
                'regleLibelle' => RegleAlerte::libelleDuCode($alerte->regle_code),
                'resume' => ResumeAlerte::lignes($alerte),
                'detecteeLe' => $alerte->detectee_le->toIso8601String(),
                'traitee' => $alerte->estTraitee(),
                'traiteeLe' => $alerte->traitee_le?->toIso8601String(),
                'traiteePar' => $alerte->traiteePar?->email,
                'note' => $alerte->note,
            ]);

        return Inertia::render('dsi/alertes/index', [
            'alertes' => $alertes,
            'filtres' => ['aTraiter' => $aTraiter],
            'regles' => RegleAlerte::query()->with('modifieePar:id,email')->orderBy('id')->get()->map(function (RegleAlerte $regle) {
                $connexion = $regle->code === RegleAlerte::CONNEXION_INHABITUELLE ? $regle->parametresConnexion() : null;

                return [
                    'id' => $regle->id,
                    'code' => $regle->code,
                    'libelle' => $regle->libelle(),
                    'active' => $regle->active,
                    'seuil' => $regle->seuil,
                    'fenetreMinutes' => $regle->seuil !== null ? $regle->fenetre_minutes : null,
                    'debut' => $connexion['debut'] ?? null,
                    'fin' => $connexion['fin'] ?? null,
                    'historiqueJours' => $connexion['historique_jours'] ?? null,
                    'modifieeLe' => $regle->updated_by_user_id !== null ? $regle->updated_at->toIso8601String() : null,
                    'modifieePar' => $regle->modifieePar?->email,
                ];
            }),
        ]);
    }

    /** Marque une alerte comme traitée. Le changement est atomique : une alerte déjà traitée ne l'est pas une seconde fois. */
    public function resolve(Request $request, Alerte $alerte): RedirectResponse
    {
        $valide = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $note = isset($valide['note']) ? trim($valide['note']) : '';

        $traitees = Alerte::query()->whereKey($alerte->id)->whereNull('traitee_le')->update([
            'traitee_le' => now()->utc(),
            'traitee_par_user_id' => $request->user()?->id,
            'note' => $note !== '' ? $note : null,
        ]);

        abort_if($traitees === 0, 403);

        // Le texte de la note reste dans l'alerte : le journal ne garde que des identifiants.
        audit()->record('alert.resolved', $alerte, context: [
            'alerte_id' => $alerte->id,
            'regle' => $alerte->regle_code,
            'avec_note' => $note !== '',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Alerte marquée comme traitée.']);

        return back();
    }

    /**
     * Modifie seuil, fenêtre, plage horaire, historique ou activation d'une règle ; l'ancienne et la nouvelle valeur
     * de chaque champ sont journalisées (les paramètres de `parametres` champ par champ, comme les colonnes).
     */
    public function updateRule(RegleAlerteRequest $request, RegleAlerte $regle): RedirectResponse
    {
        $modifiee = DB::transaction(function () use ($request, $regle): bool {
            $courante = RegleAlerte::query()->whereKey($regle->id)->lockForUpdate()->firstOrFail();
            $reglage = $request->reglage();
            $parametres = $reglage['parametres'] ?? [];
            unset($reglage['parametres']);

            $courante->fill($reglage);
            $changes = ModelChanges::of($courante);

            // Comparaison aux valeurs effectives (repli sur la configuration) ; le jsonb ne garde pas l'ordre des clés,
            // d'où une comparaison clé par clé plutôt que celle du tableau entier.
            $avant = $courante->parametresConnexion();
            foreach ($parametres as $cle => $valeur) {
                if ($avant[$cle] !== $valeur) {
                    $changes[$cle] = [$avant[$cle], $valeur];
                }
            }

            if ($changes === []) {
                return false;
            }

            if ($parametres !== []) {
                $courante->parametres = [...$courante->parametres, ...$parametres];
            }

            $courante->updated_by_user_id = $request->user()?->id;
            $courante->save();

            audit()->record('alert_rule.updated', $courante, context: ['regle' => $courante->code, 'changes' => $changes]);

            return true;
        });

        Inertia::flash('toast', $modifiee
            ? ['type' => 'success', 'message' => 'Règle modifiée.']
            : ['type' => 'success', 'message' => 'Aucun changement à enregistrer.']);

        return back();
    }
}

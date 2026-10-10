<?php

namespace App\Http\Controllers\Praticien;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dossier\CompteRenduRequest;
use App\Models\CompteRendu;
use App\Models\CompteRenduVersion;
use App\Models\Patient;
use App\Models\Praticien;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Comptes-rendus de consultation (PRA-05) : une modification ajoute une version, jamais d'écrasement (RG-10). */
class CompteRenduController extends Controller
{
    public function store(CompteRenduRequest $request, Patient $patient): RedirectResponse
    {
        Gate::authorize('ouvrirDossier', $patient);
        $fiche = $this->fiche($request);

        $compteRendu = DB::transaction(function () use ($request, $patient, $fiche) {
            $compteRendu = CompteRendu::create([
                'patient_id' => $patient->id,
                'praticien_id' => $fiche->id,
                'rendez_vous_id' => $request->validated('rendez_vous_id'),
            ]);
            CompteRenduVersion::create(['compte_rendu_id' => $compteRendu->id, 'numero' => 1, 'contenu' => $request->validated('contenu')]);

            return $compteRendu;
        });

        audit()->record('compte_rendu.created', $compteRendu, context: $this->contexte($compteRendu, 1));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Compte-rendu enregistré.']);

        return to_route('praticien.comptes-rendus.show', $compteRendu);
    }

    public function show(Request $request, CompteRendu $compteRendu): Response
    {
        Gate::authorize('view', $compteRendu);
        $timezone = (string) config('medlink.agenda.timezone');
        $derniere = $compteRendu->derniereVersion;
        $patient = $compteRendu->patient;
        $avecVersions = Gate::allows('viewVersions', $compteRendu);

        audit()->record('compte_rendu.viewed', $compteRendu, context: $this->contexte($compteRendu, $derniere->numero));
        if ($avecVersions) {
            audit()->record('compte_rendu.versions_viewed', $compteRendu, context: $this->contexte($compteRendu, $derniere->numero));
        }

        return Inertia::render('praticien/comptes-rendus/show', [
            'compteRendu' => [
                'id' => $compteRendu->id,
                'patient' => ['id' => $patient->id, 'nom' => "{$patient->first_name} {$patient->last_name}", 'dossier' => $patient->record_number],
                'auteur' => $compteRendu->praticien->user->name,
                'contenu' => $derniere->contenu,
                'version' => $derniere->numero,
                'date' => $derniere->created_at->setTimezone($timezone)->toIso8601String(),
                'modifiable' => Gate::allows('update', $compteRendu),
            ],
            'versions' => $avecVersions
                ? $compteRendu->versions->map(fn (CompteRenduVersion $version) => [
                    'numero' => $version->numero,
                    'date' => $version->created_at->setTimezone($timezone)->toIso8601String(),
                    'contenu' => $version->contenu,
                ])->reverse()->values()
                : null,
        ]);
    }

    public function update(CompteRenduRequest $request, CompteRendu $compteRendu): RedirectResponse
    {
        Gate::authorize('update', $compteRendu);

        $numero = DB::transaction(function () use ($request, $compteRendu) {
            CompteRendu::query()->whereKey($compteRendu->id)->lockForUpdate()->first();
            $numero = (int) $compteRendu->versions()->max('numero') + 1;
            CompteRenduVersion::create(['compte_rendu_id' => $compteRendu->id, 'numero' => $numero, 'contenu' => $request->validated('contenu')]);
            $compteRendu->touch();

            return $numero;
        });

        audit()->record('compte_rendu.versioned', $compteRendu, context: $this->contexte($compteRendu, $numero));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Version {$numero} enregistrée."]);

        return to_route('praticien.comptes-rendus.show', $compteRendu);
    }

    /** @return array<string, int> Identifiants seulement : jamais le contenu (SEC-06). */
    private function contexte(CompteRendu $compteRendu, int $numero): array
    {
        return [
            'patient_id' => $compteRendu->patient_id,
            'praticien_id' => $compteRendu->praticien_id,
            'compte_rendu_id' => $compteRendu->id,
            'numero' => $numero,
        ];
    }

    private function fiche(Request $request): Praticien
    {
        return $request->user()->praticien ?? abort(403);
    }
}

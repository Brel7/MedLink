<?php

namespace App\Http\Controllers\Referentiel;

use App\Audit\ModelChanges;
use App\Events\DisponibilitesModifiees;
use App\Http\Controllers\Controller;
use App\Http\Requests\Referentiel\UpdateCliniqueRequest;
use App\Models\Clinique;
use App\Models\Fermeture;
use App\Models\Trajet;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CliniqueController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('administratif/referentiel/cliniques/index', [
            'cliniques' => Clinique::withCount('praticiens')->orderBy('nom')->get()
                ->map(fn (Clinique $clinique) => [
                    'id' => $clinique->id,
                    'nom' => $clinique->nom,
                    'ville' => $clinique->ville,
                    'adresse' => $clinique->adresse,
                    'couleur' => $clinique->couleur,
                    'active' => $clinique->active,
                    'praticiens' => $clinique->praticiens_count,
                ]),
            'trajets' => Trajet::with('cliniqueA', 'cliniqueB')->get()
                ->map(fn (Trajet $trajet) => [
                    'id' => $trajet->id,
                    'libelle' => collect([$trajet->cliniqueA->nom, $trajet->cliniqueB->nom])->sort()->implode(' – '),
                    'dureeMinutes' => $trajet->duree_minutes,
                ])
                ->sortBy('libelle')
                ->values(),
        ]);
    }

    public function edit(Clinique $clinique): Response
    {
        return Inertia::render('administratif/referentiel/cliniques/edit', [
            'clinique' => $clinique->only(['id', 'nom', 'ville', 'adresse', 'couleur', 'active']),
            'fermetures' => $clinique->fermetures()
                ->whereDate('date', '>=', today())
                ->orderBy('date')
                ->get()
                ->map(fn (Fermeture $fermeture) => [
                    'id' => $fermeture->id,
                    'date' => $fermeture->date->toDateString(),
                    'libelle' => $fermeture->libelle,
                ]),
        ]);
    }

    public function update(UpdateCliniqueRequest $request, Clinique $clinique): RedirectResponse
    {
        $clinique->fill($request->validated());
        $changes = ModelChanges::of($clinique);
        $clinique->save();

        if ($changes !== []) {
            audit()->record('referentiel.clinique.updated', $clinique, context: ['changes' => $changes]);
        }

        // PRA-03 : une clinique désactivée retire leurs créneaux aux praticiens qui y exercent.
        if ($clinique->wasChanged('active') && ! $clinique->active) {
            $clinique->praticiens()->pluck('praticiens.id')->each(fn ($id) => DisponibilitesModifiees::dispatch((int) $id));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Clinique enregistrée.']);

        return to_route('administratif.referentiel.cliniques.edit', $clinique);
    }
}

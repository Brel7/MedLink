<?php

namespace App\Http\Controllers\Referentiel;

use App\Events\DisponibilitesModifiees;
use App\Http\Controllers\Controller;
use App\Http\Requests\Referentiel\StoreFermetureRequest;
use App\Models\Clinique;
use App\Models\Fermeture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class FermetureController extends Controller
{
    public function store(StoreFermetureRequest $request, Clinique $clinique): RedirectResponse
    {
        /** @var Fermeture $fermeture */
        $fermeture = $clinique->fermetures()->create($request->validated());

        audit()->record('referentiel.fermeture.created', $fermeture, context: [
            'clinique_id' => $clinique->id,
            'date' => $fermeture->date->toDateString(),
        ]);

        // PRA-03 : chaque praticien rattaché vérifie ses rendez-vous de ce jour-là.
        $clinique->praticiens()->pluck('praticiens.id')->each(fn ($id) => DisponibilitesModifiees::dispatch((int) $id));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fermeture ajoutée.']);

        return back();
    }

    public function destroy(Fermeture $fermeture): RedirectResponse
    {
        Gate::authorize('delete', $fermeture);

        $fermeture->delete();

        audit()->record('referentiel.fermeture.deleted', $fermeture, context: [
            'clinique_id' => $fermeture->clinique_id,
            'date' => $fermeture->date->toDateString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fermeture supprimée.']);

        return back();
    }
}

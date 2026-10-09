<?php

namespace App\Http\Controllers\Referentiel;

use App\Audit\ModelChanges;
use App\Http\Controllers\Controller;
use App\Models\Trajet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Temps de trajet entre cliniques (spec §9), réglés par l'administratif. */
class TrajetController extends Controller
{
    public function update(Request $request, Trajet $trajet): RedirectResponse
    {
        // Mêmes bornes que la contrainte en base : 1 h à 10 h, par pas de 5 minutes.
        $validated = $request->validate(
            ['duree_minutes' => ['required', 'integer', 'between:60,600', 'multiple_of:5']],
            [
                'duree_minutes.between' => 'Le temps de trajet doit être compris entre 60 et 600 minutes.',
                'duree_minutes.multiple_of' => 'Le temps de trajet doit être un multiple de 5 minutes.',
            ],
        );

        $trajet->fill($validated);
        $changes = ModelChanges::of($trajet);
        $trajet->save();

        if ($changes !== []) {
            audit()->record('referentiel.trajet.updated', $trajet, context: ['changes' => $changes]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Temps de trajet enregistré.']);

        return to_route('administratif.referentiel.cliniques.index');
    }
}

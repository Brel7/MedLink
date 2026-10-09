<?php

namespace App\Http\Controllers\Referentiel;

use App\Audit\ModelChanges;
use App\Http\Controllers\Controller;
use App\Http\Requests\Referentiel\SpecialiteRequest;
use App\Models\Specialite;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SpecialiteController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('administratif/referentiel/specialites/index', [
            'specialites' => Specialite::orderBy('libelle')->get(['id', 'libelle', 'duree_minutes', 'active']),
        ]);
    }

    public function store(SpecialiteRequest $request): RedirectResponse
    {
        $specialite = Specialite::create($request->validated());

        audit()->record('referentiel.specialite.created', $specialite, context: [
            'libelle' => $specialite->libelle,
            'duree_minutes' => $specialite->duree_minutes,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Spécialité ajoutée.']);

        return to_route('administratif.referentiel.specialites.index');
    }

    public function update(SpecialiteRequest $request, Specialite $specialite): RedirectResponse
    {
        $specialite->fill($request->validated());
        $changes = ModelChanges::of($specialite);
        $specialite->save();

        if ($changes !== []) {
            audit()->record('referentiel.specialite.updated', $specialite, context: ['changes' => $changes]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Spécialité enregistrée.']);

        return to_route('administratif.referentiel.specialites.index');
    }
}

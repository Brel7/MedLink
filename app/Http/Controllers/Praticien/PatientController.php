<?php

namespace App\Http\Controllers\Praticien;

use App\Dossier\DossierPresenter;
use App\Dossier\RelationTherapeutique;
use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\Praticien;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** « Mes patients » et dossier du patient (PRA-04) : seulement les patients en relation thérapeutique. */
class PatientController extends Controller
{
    public function index(Request $request, RelationTherapeutique $relation, DossierPresenter $presenter): Response
    {
        // Praticien dont la fiche n'est pas encore complétée par l'administration : message, pas de 403.
        $fiche = $request->user()->praticien;
        if ($fiche === null) {
            return Inertia::render('praticien/patients/index', ['patients' => [], 'fiche' => false]);
        }

        $patients = $relation->patientsDe($fiche)->get()
            ->map(fn (Patient $patient) => [
                'id' => $patient->id,
                'nom' => "{$patient->first_name} {$patient->last_name}",
                'dossier' => $patient->record_number,
                ...$presenter->reperes($patient, $fiche),
            ])
            ->sortBy('nom', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return Inertia::render('praticien/patients/index', ['patients' => $patients, 'fiche' => true]);
    }

    public function show(Request $request, Patient $patient, DossierPresenter $presenter): Response
    {
        Gate::authorize('ouvrirDossier', $patient);
        $fiche = $this->fiche($request);

        audit()->record('dossier.viewed', $patient, context: ['patient_id' => $patient->id, 'praticien_id' => $fiche->id]);

        return Inertia::render('praticien/patients/show', $presenter->pour($patient, $fiche));
    }

    private function fiche(Request $request): Praticien
    {
        return $request->user()->praticien ?? abort(403);
    }
}

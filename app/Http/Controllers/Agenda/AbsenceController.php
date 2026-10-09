<?php

namespace App\Http\Controllers\Agenda;

use App\Agenda\ExclusionViolation;
use App\Events\DisponibilitesModifiees;
use App\Http\Controllers\Controller;
use App\Http\Requests\Agenda\AbsenceRequest;
use App\Models\Absence;
use App\Models\Praticien;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Absences du praticien connecté (PRA-03). */
class AbsenceController extends Controller
{
    public function store(AbsenceRequest $request): RedirectResponse
    {
        /** @var Praticien $fiche */
        $fiche = $request->praticien();
        $donnees = $request->absence();

        try {
            $absence = DB::transaction(fn () => Absence::create([...$donnees, 'praticien_id' => $fiche->id]));
        } catch (QueryException $e) {
            if (! ExclusionViolation::isExclusion($e)) {
                throw $e;
            }

            throw ValidationException::withMessages(['debut' => 'Cette absence chevauche une autre de vos absences.']);
        }

        audit()->record('absence.created', $absence, context: [
            'debut' => $donnees['debut']->toIso8601String(),
            'fin' => $donnees['fin']->toIso8601String(),
            'clinique_id' => $donnees['clinique_id'],
        ]);

        return $this->saved($fiche, 'Absence enregistrée.');
    }

    public function destroy(Absence $absence): RedirectResponse
    {
        Gate::authorize('delete', $absence);

        $absence->delete();
        $timezone = (string) config('medlink.agenda.timezone');
        audit()->record('absence.deleted', $absence, context: [
            'debut' => $absence->debut->setTimezone($timezone)->toIso8601String(),
            'fin' => $absence->fin->setTimezone($timezone)->toIso8601String(),
            'clinique_id' => $absence->clinique_id,
        ]);

        return $this->saved($absence->praticien, 'Absence supprimée.');
    }

    private function saved(Praticien $fiche, string $message): RedirectResponse
    {
        DisponibilitesModifiees::dispatch($fiche->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('praticien.disponibilites.index');
    }
}

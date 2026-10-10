<?php

namespace App\Http\Controllers\Patient;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\RendezVous\CreneauxRequest;
use App\Models\RendezVous;
use App\RendezVous\BookingRules;
use App\RendezVous\RechercheCreneaux;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/** Recherche de créneaux libres par le patient (PAT-04), y compris pour reporter un rendez-vous. */
class CreneauController extends Controller
{
    public function __invoke(CreneauxRequest $request, RechercheCreneaux $recherche, BookingRules $rules): Response
    {
        $patient = $request->user()?->patient;
        $remplace = null;

        if ($request->filtre('remplace') !== null) {
            abort_if($patient === null, 404);
            $remplace = RendezVous::query()->where('patient_id', $patient->id)->findOrFail($request->filtre('remplace'));
            abort_unless($rules->modifiablePar($remplace, Role::Patient, CarbonImmutable::now()), 403);
        }

        return Inertia::render('patient/rendez-vous/nouveau', [
            ...$recherche->semaine(
                $request->jour(),
                $remplace === null ? $request->filtre('specialite') : null,
                $request->filtre('clinique'),
                $remplace !== null ? $remplace->praticien_id : $request->filtre('praticien'),
            ),
            'dossier' => $patient !== null,
            'remplace' => $remplace === null ? null : [
                'id' => $remplace->id,
                'debut' => $remplace->debut->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String(),
                'praticienNom' => $remplace->praticien->user->name,
            ],
        ]);
    }
}

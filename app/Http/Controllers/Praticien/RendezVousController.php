<?php

namespace App\Http\Controllers\Praticien;

use App\Enums\Role;
use App\Enums\StatutRendezVous;
use App\Http\Controllers\Controller;
use App\Http\Requests\RendezVous\CreneauxRequest;
use App\Http\Requests\RendezVous\DeplacementRequest;
use App\Models\RendezVous;
use App\Models\User;
use App\RendezVous\BookingRules;
use App\RendezVous\BookingService;
use App\RendezVous\RechercheCreneaux;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Rendez-vous de l'agenda du praticien : détail, annulation, déplacement, non honoré (PRA-08). */
class RendezVousController extends Controller
{
    public function show(CreneauxRequest $request, RendezVous $rendezVous, RechercheCreneaux $recherche, BookingRules $rules): Response
    {
        Gate::authorize('view', $rendezVous);

        $timezone = (string) config('medlink.agenda.timezone');
        $now = CarbonImmutable::now();
        $patient = $rendezVous->patient;

        return Inertia::render('praticien/rendez-vous/show', [
            'rendezVous' => [
                'id' => $rendezVous->id,
                'debut' => $rendezVous->debut->setTimezone($timezone)->toIso8601String(),
                'fin' => $rendezVous->fin->setTimezone($timezone)->toIso8601String(),
                'statut' => $rendezVous->statut->value,
                'patientNom' => "{$patient->first_name} {$patient->last_name}",
                'dossier' => $patient->record_number,
                'clinique' => $rendezVous->clinique->only(['nom', 'couleur']),
                'motif' => $rendezVous->motif,
                'modifiable' => $rules->modifiablePar($rendezVous, Role::Praticien, $now),
                'nonHonorable' => $rendezVous->statut === StatutRendezVous::Confirme && ! $rendezVous->debut->greaterThan($now),
            ],
            'dossierUrl' => route('praticien.patients.show', $rendezVous->patient_id, false),
            'patientId' => $rendezVous->patient_id,
            // Le praticien déplace sans délai minimum, vers ses propres créneaux libres dans la clinique choisie par le patient.
            ...$recherche->semaine(
                $request->jour(),
                clinique: $rendezVous->clinique_id,
                praticien: $rendezVous->praticien_id,
                delaiMinimum: false,
            ),
        ]);
    }

    public function destroy(Request $request, RendezVous $rendezVous, BookingService $booking): RedirectResponse
    {
        Gate::authorize('update', $rendezVous);
        $booking->annuler($rendezVous, $this->auteur($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rendez-vous annulé. Le patient est prévenu.']);

        return to_route('praticien.agenda');
    }

    public function move(DeplacementRequest $request, RendezVous $rendezVous, BookingService $booking): RedirectResponse
    {
        Gate::authorize('update', $rendezVous);
        $nouveau = $booking->reporter($rendezVous, $request->clinique(), $request->debut(), $this->auteur($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rendez-vous déplacé. Le patient est prévenu.']);

        return to_route('praticien.rendez-vous.show', $nouveau);
    }

    public function noShow(Request $request, RendezVous $rendezVous, BookingService $booking): RedirectResponse
    {
        Gate::authorize('update', $rendezVous);
        $booking->marquerNonHonore($rendezVous, $this->auteur($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rendez-vous marqué non honoré.']);

        return back();
    }

    private function auteur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

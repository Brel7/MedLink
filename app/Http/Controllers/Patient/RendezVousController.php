<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\RendezVous\ReservationRequest;
use App\Models\Clinique;
use App\Models\Praticien;
use App\Models\RendezVous;
use App\Models\User;
use App\RendezVous\BookingService;
use App\RendezVous\RendezVousPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Rendez-vous du patient connecté (PAT-05 à PAT-07). */
class RendezVousController extends Controller
{
    /** À venir : confirmés futurs, le plus proche d'abord. Passés : tout le reste, le plus récent d'abord. */
    public function index(Request $request, RendezVousPresenter $presenter): Response
    {
        $patient = $request->user()?->patient;
        $now = CarbonImmutable::now();
        $tous = $patient === null ? collect() : RendezVous::query()
            ->where('patient_id', $patient->id)
            ->with(['clinique', 'praticien.user', 'praticien.specialite'])
            ->get();
        [$aVenir, $passes] = $tous->partition(fn (RendezVous $rdv) => $rdv->statut->value === 'confirme' && $rdv->debut->greaterThan($now));

        return Inertia::render('patient/rendez-vous/index', [
            'dossier' => $patient !== null,
            'aVenir' => $aVenir->sortBy(fn (RendezVous $rdv) => $rdv->debut->getTimestamp())
                ->map(fn (RendezVous $rdv) => $presenter->pourPatient($rdv, $now))->values(),
            'passes' => $passes->sortByDesc(fn (RendezVous $rdv) => $rdv->debut->getTimestamp())
                ->map(fn (RendezVous $rdv) => $presenter->pourPatient($rdv, $now))->values(),
        ]);
    }

    public function store(ReservationRequest $request, BookingService $booking): RedirectResponse
    {
        /** @var User $compte */
        $compte = $request->user();
        $remplace = $request->remplace();

        $booking->reserver(
            $request->patient(),
            Praticien::query()->findOrFail((int) $request->validated('praticien_id')),
            Clinique::query()->findOrFail((int) $request->validated('clinique_id')),
            $request->debut(),
            $request->motif(),
            $compte,
            $remplace,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => $remplace ? 'Rendez-vous déplacé.' : 'Rendez-vous confirmé.']);

        return to_route('patient.rendez-vous.index');
    }
}

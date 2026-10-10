<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\RendezVous\ReservationRequest;
use App\Models\Clinique;
use App\Models\Praticien;
use App\Models\User;
use App\RendezVous\BookingService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** Rendez-vous du patient connecté (PAT-05 à PAT-07). */
class RendezVousController extends Controller
{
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

        return to_route('patient.dashboard');
    }
}

<?php

namespace App\Http\Controllers\Administratif;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\RendezVous\CreneauxRequest;
use App\Http\Requests\RendezVous\DeplacementRequest;
use App\Http\Requests\RendezVous\ReservationStandardRequest;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Models\User;
use App\RendezVous\BookingRules;
use App\RendezVous\BookingService;
use App\RendezVous\RechercheCreneaux;
use App\RendezVous\RendezVousPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rendez-vous pris par le standard (ADM-07) : le dossier se retrouve par son numéro exact (aucune
 * recherche par nom, aucune liste), et le motif n'est ni saisi, ni affiché, ni transmis au navigateur.
 */
class RendezVousController extends Controller
{
    public function index(Request $request, RendezVousPresenter $presenter): Response
    {
        $saisie = $request->query('dossier');
        $numero = is_string($saisie) && trim($saisie) !== '' ? Patient::normalizeRecordNumber($saisie) : null;
        $patient = $numero === null ? null : Patient::query()->where('record_number', $numero)->first();

        if ($patient !== null) {
            audit()->record('rendez_vous.record_viewed', $patient, context: ['record_number' => $patient->record_number]);
        }

        return Inertia::render('administratif/rendez-vous/index', [
            'dossier' => $numero,
            'introuvable' => $numero !== null && $patient === null,
            'patient' => $patient === null ? null : [
                ...$this->identite($patient),
                'telephone' => $patient->phone,
                // Sans compte actif, le patient ne reçoit aucun email : le standard le prévient par téléphone.
                'compte' => $patient->user !== null && $patient->user->status === UserStatus::Active,
                'rendezVous' => $this->rendezVous($patient, $presenter),
            ],
        ]);
    }

    public function create(CreneauxRequest $request, Patient $patient, RechercheCreneaux $recherche, BookingRules $rules): Response
    {
        // L'identité du dossier est consultée ici aussi : l'adresse porte l'identifiant interne, pas le numéro.
        audit()->record('rendez_vous.record_viewed', $patient, context: ['record_number' => $patient->record_number]);
        $remplace = null;

        if ($request->filtre('remplace') !== null) {
            $remplace = RendezVous::query()->where('patient_id', $patient->id)->findOrFail($request->filtre('remplace'));
            abort_unless($rules->modifiablePar($remplace, Role::Administratif, CarbonImmutable::now()), 403);
        }

        return Inertia::render('administratif/rendez-vous/nouveau', [
            // Le standard réserve sans délai minimum, comme le praticien.
            ...$recherche->semaine(
                $request->jour(),
                $remplace === null ? $request->filtre('specialite') : null,
                $request->filtre('clinique'),
                $remplace !== null ? $remplace->praticien_id : $request->filtre('praticien'),
                delaiMinimum: false,
            ),
            'patient' => $this->identite($patient),
            'remplace' => $remplace === null ? null : [
                'id' => $remplace->id,
                'debut' => $remplace->debut->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String(),
                'praticienNom' => $remplace->praticien->user->name,
            ],
        ]);
    }

    public function store(ReservationStandardRequest $request, Patient $patient, BookingService $booking): RedirectResponse
    {
        $booking->reserver($patient, $request->praticien(), $request->clinique(), $request->debut(), null, $this->auteur($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rendez-vous confirmé.']);

        return $this->retour($patient);
    }

    public function destroy(Request $request, RendezVous $rendezVous, BookingService $booking): RedirectResponse
    {
        Gate::authorize('update', $rendezVous);
        $booking->annuler($rendezVous, $this->auteur($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rendez-vous annulé. Le praticien est prévenu.']);

        return $this->retour($rendezVous->patient);
    }

    public function move(DeplacementRequest $request, RendezVous $rendezVous, BookingService $booking): RedirectResponse
    {
        Gate::authorize('update', $rendezVous);
        $booking->reporter($rendezVous, $request->clinique(), $request->debut(), $this->auteur($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rendez-vous déplacé.']);

        return $this->retour($rendezVous->patient);
    }

    /** @return array{id: int, dossier: string, nom: string} */
    private function identite(Patient $patient): array
    {
        return [
            'id' => $patient->id,
            'dossier' => $patient->record_number,
            'nom' => "{$patient->first_name} {$patient->last_name}",
        ];
    }

    /** @return list<array<string, mixed>> À venir d'abord (le plus proche en tête), puis l'historique récent. */
    private function rendezVous(Patient $patient, RendezVousPresenter $presenter): array
    {
        $now = CarbonImmutable::now();
        $tous = $patient->rendezVous()->with(['clinique', 'praticien.user', 'praticien.specialite'])->get();
        [$aVenir, $passes] = $tous->partition(fn (RendezVous $rdv) => $rdv->statut->value === 'confirme' && $rdv->debut->greaterThan($now));

        return array_values($aVenir->sortBy(fn (RendezVous $rdv) => $rdv->debut->getTimestamp())
            ->concat($passes->sortByDesc(fn (RendezVous $rdv) => $rdv->debut->getTimestamp())->take(10))
            ->map(fn (RendezVous $rdv) => $presenter->pourStandard($rdv, $now))
            ->all());
    }

    private function retour(Patient $patient): RedirectResponse
    {
        return to_route('administratif.rendez-vous.index', ['dossier' => $patient->record_number]);
    }

    private function auteur(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}

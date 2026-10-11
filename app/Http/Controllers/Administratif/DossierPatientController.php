<?php

namespace App\Http\Controllers\Administratif;

use App\Activation\ActivationCodeIssuer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\DossierPatientRequest;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Dossiers patients (ADM-04, RG-09) : création après contrôle de l'identité sur pièce et émission du
 * code d'activation remis en clinique. L'identité étant chiffrée, un dossier se retrouve par son numéro.
 */
class DossierPatientController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $numero = $request->validate(['numero' => ['nullable', 'string', 'max:20']])['numero'] ?? null;
        $numero = is_string($numero) ? Patient::normalizeRecordNumber($numero) : '';

        if ($numero !== '') {
            $patient = Patient::where('record_number', $numero)->first();
            if ($patient !== null) {
                return to_route('administratif.dossiers.show', $patient);
            }
        }

        // Cible du lien « Retour aux dossiers » de la page du code : celle-ci, chiffrée dans l'historique, n'y est plus lisible.
        Inertia::clearHistory();

        return Inertia::render('administratif/dossiers/index', [
            'numero' => $numero,
            'introuvable' => $numero !== '',
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('administratif/dossiers/create');
    }

    public function store(DossierPatientRequest $request): RedirectResponse
    {
        $patient = DB::transaction(fn () => Patient::create([
            'record_number' => Patient::prochainNumero(),
            'last_name' => $request->string('nom')->value(),
            'first_name' => $request->string('prenom')->value(),
            'birth_date' => $request->string('date_naissance')->value(),
            'phone' => $request->input('telephone'),
            'identite_controlee_le' => now(),
            'identite_controlee_par_user_id' => $request->user()?->id,
        ]));

        // Identifiants seulement : jamais le nom ni la date de naissance dans le journal.
        audit()->record('patient.created', $patient, context: ['patient_id' => $patient->id, 'record_number' => $patient->record_number]);
        audit()->record('patient.identity_verified', $patient, context: ['patient_id' => $patient->id, 'record_number' => $patient->record_number]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Dossier {$patient->record_number} créé."]);

        return to_route('administratif.dossiers.show', $patient);
    }

    public function show(Patient $patient): Response
    {
        audit()->record('patient.viewed', $patient, context: ['patient_id' => $patient->id, 'record_number' => $patient->record_number]);

        // Fiche affichée après la page du code (rechargement, nouvelle visite) : la clé de l'historique chiffré est effacée.
        Inertia::clearHistory();

        return Inertia::render('administratif/dossiers/show', $this->fiche($patient));
    }

    /** Enregistre le contrôle d'identité d'un dossier existant ; un contrôle déjà enregistré n'est pas réécrit. */
    public function verifyIdentity(Request $request, Patient $patient): RedirectResponse
    {
        $request->validate(['identite_controlee' => ['accepted']], [
            'identite_controlee.accepted' => 'Cochez la case après avoir contrôlé la pièce d’identité.',
        ]);

        $modifie = Patient::whereKey($patient->id)->whereNull('identite_controlee_le')->update([
            'identite_controlee_le' => now(),
            'identite_controlee_par_user_id' => $request->user()?->id,
        ]);

        if ($modifie === 1) {
            audit()->record('patient.identity_verified', $patient, context: ['patient_id' => $patient->id, 'record_number' => $patient->record_number]);
        }

        return back();
    }

    /**
     * Le code en clair n'existe que dans cette réponse (RG-09) : ni session, ni cache du navigateur.
     * Le client Inertia garde la page dans l'historique et la réafficherait sur « Précédent » : elle y est
     * chiffrée, et la clé est effacée à l'affichage suivant de la liste, de la fiche ou à la déconnexion.
     */
    public function issueCode(Request $request, Patient $patient, ActivationCodeIssuer $issuer): HttpResponse
    {
        if ($patient->isActivated()) {
            throw ValidationException::withMessages(['dossier' => 'Ce dossier est déjà rattaché à un compte patient.']);
        }
        if ($patient->identite_controlee_le === null) {
            throw ValidationException::withMessages(['identite' => 'Contrôlez la pièce d’identité avant d’émettre un code.']);
        }

        $code = $issuer->issue($patient);

        Inertia::encryptHistory();
        $reponse = Inertia::render('administratif/dossiers/show', [...$this->fiche($patient), 'code' => $code])->toResponse($request);
        $reponse->headers->set('Cache-Control', 'no-store, private');

        return $reponse;
    }

    /** Recharger la page du code (adresse du POST) ramène à la fiche : le code n'est jamais réaffiché. */
    public function reloadCode(Patient $patient): RedirectResponse
    {
        return to_route('administratif.dossiers.show', $patient);
    }

    /** @return array<string, mixed> */
    private function fiche(Patient $patient): array
    {
        return [
            'patient' => [
                'id' => $patient->id,
                'numero' => $patient->record_number,
                'nom' => $patient->last_name,
                'prenom' => $patient->first_name,
                'dateNaissance' => $patient->birth_date,
                'telephone' => $patient->phone,
                'compteRattache' => $patient->isActivated(),
                'identiteControleeLe' => $patient->identite_controlee_le?->toIso8601String(),
                'identiteControleePar' => $patient->identiteControleePar?->name,
            ],
            'validiteJours' => (int) config('medlink.activation.code_ttl_days'),
        ];
    }
}

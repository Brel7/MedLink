<?php

namespace App\Http\Controllers\Administratif;

use App\Administration\GestionComptes;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Administration\CompteRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Comptes (ADM-02) : l'administratif crée les comptes du personnel sans rôle, les désactive ou les réactive
 * et émet des mots de passe temporaires. Les rôles et le MFA relèvent du DSI (DSI-01).
 */
class CompteController extends Controller
{
    public function __construct(private readonly GestionComptes $comptes) {}

    public function index(Request $request): Response
    {
        $filtres = $request->validate([
            'recherche' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', 'string', Rule::in(['aucun', ...array_column(Role::cases(), 'value')])],
            'statut' => ['nullable', 'string', Rule::in([UserStatus::Active->value, UserStatus::Disabled->value])],
        ]);
        $recherche = trim((string) ($filtres['recherche'] ?? ''));
        $role = (string) ($filtres['role'] ?? '');
        $statut = (string) ($filtres['statut'] ?? '');
        $moi = $request->user();

        $comptes = User::query()
            ->with('roles')
            ->when($recherche !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('name', 'ilike', '%'.addcslashes($recherche, '%_\\').'%')
                ->orWhere('email', 'ilike', '%'.addcslashes($recherche, '%_\\').'%')))
            ->when($role === 'aucun', fn ($query) => $query->doesntHave('roles'))
            ->when($role !== '' && $role !== 'aucun', fn ($query) => $query->role($role))
            ->when($statut !== '', fn ($query) => $query->where('status', $statut))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (User $user) => [
                'id' => $user->id,
                'nom' => $user->name,
                'email' => $user->email,
                'role' => $user->primaryRole()?->label(),
                'actif' => $user->status === UserStatus::Active,
                'verrouille' => $user->isLocked(),
                'derniereConnexion' => $user->last_login_at?->toIso8601String(),
                'estSoi' => $user->is($moi),
                'motDePasseTemporaire' => $this->comptes->refusMotDePasse($user) === null,
            ]);

        // Cible du lien « Retour aux comptes » : la page du mot de passe, chiffrée dans l'historique, n'y est plus lisible.
        Inertia::clearHistory();

        return Inertia::render('administratif/comptes/index', [
            'comptes' => $comptes,
            'filtres' => ['recherche' => $recherche, 'role' => $role, 'statut' => $statut],
            'roles' => array_map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label()], Role::cases()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('administratif/comptes/create');
    }

    public function store(CompteRequest $request): HttpResponse
    {
        [$user, $motDePasse] = $this->comptes->creer($request->string('name')->value(), $request->string('email')->value());

        return $this->afficherMotDePasse($request, $user, $motDePasse);
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->comptes->desactiver($user, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Compte désactivé. Ses sessions sont fermées.']);

        return back();
    }

    public function reactivate(Request $request, User $user): RedirectResponse
    {
        $this->comptes->reactiver($user, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Compte réactivé.']);

        return back();
    }

    public function temporaryPassword(Request $request, User $user): HttpResponse
    {
        $motDePasse = $this->comptes->nouveauMotDePasse($user, $request->user());

        return $this->afficherMotDePasse($request, $user, $motDePasse);
    }

    /** Recharger la page du mot de passe (adresse du POST) ramène à la liste : il n'est jamais réaffiché. */
    public function reloadTemporaryPassword(): RedirectResponse
    {
        return to_route('administratif.comptes.index');
    }

    /**
     * Le mot de passe en clair n'existe que dans cette réponse (spec SP5 R5) : ni session, ni flash,
     * ni cache du navigateur. Recharger la page ramène à la liste, sans lui. Le client Inertia garde la page
     * dans l'historique et la réafficherait sur « Précédent » : elle y est chiffrée, et la clé est effacée
     * à l'affichage suivant de la liste ou à la déconnexion.
     */
    private function afficherMotDePasse(Request $request, User $user, string $motDePasse): HttpResponse
    {
        Inertia::encryptHistory();
        $reponse = Inertia::render('administratif/comptes/mot-de-passe', [
            'compte' => ['nom' => $user->name, 'email' => $user->email],
            'motDePasse' => $motDePasse,
        ])->toResponse($request);
        $reponse->headers->set('Cache-Control', 'no-store, private');

        return $reponse;
    }
}

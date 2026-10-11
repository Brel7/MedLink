<?php

namespace App\Http\Controllers\Dsi;

use App\Administration\GestionRoles;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Rôles et accès (DSI-01) : le DSI attribue, retire ou remplace le rôle d'un compte du personnel et réinitialise son MFA. */
class RoleController extends Controller
{
    public function __construct(private readonly GestionRoles $roles) {}

    public function index(Request $request): Response
    {
        $moi = $request->user();
        $comptes = User::query()
            ->with('roles')
            ->whereDoesntHave('roles', fn ($query) => $query->where('name', Role::Patient->value))
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'nom' => $user->name,
                'email' => $user->email,
                'role' => $user->primaryRole()?->value,
                'roleLibelle' => $user->primaryRole()?->label(),
                'mfaActive' => $user->two_factor_confirmed_at !== null,
                'actif' => $user->status === UserStatus::Active,
                'estSoi' => $user->is($moi),
                'premiereConnexionAttendue' => $user->must_change_password,
            ]);

        return Inertia::render('dsi/roles/index', [
            'comptes' => $comptes,
            'roles' => array_map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label()], self::rolesAttribuables()),
        ]);
    }

    public function assign(Request $request, User $user): RedirectResponse
    {
        $valide = $request->validate([
            'role' => ['required', 'string', Rule::in(array_column(self::rolesAttribuables(), 'value'))],
        ]);

        $this->roles->attribuer($user, Role::from($valide['role']), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rôle attribué. Les sessions du compte sont fermées.']);

        return back();
    }

    public function revoke(Request $request, User $user): RedirectResponse
    {
        $this->roles->retirer($user, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rôle retiré.']);

        return back();
    }

    public function resetMfa(Request $request, User $user): RedirectResponse
    {
        $this->roles->reinitialiserMfa($user, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Second facteur réinitialisé. Il sera redemandé à la prochaine connexion.']);

        return back();
    }

    /** @return list<Role> Le rôle patient n'est jamais attribué par écran (RG-09). */
    private static function rolesAttribuables(): array
    {
        return [Role::Praticien, Role::Administratif, Role::Dsi];
    }
}

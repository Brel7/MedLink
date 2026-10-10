<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\Maintenance;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Minimisation (INPDP) : seuls les champs utiles à l'interface quittent le serveur.
            'auth' => [
                'user' => $this->sharedUser($request->user()),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // Minuterie de la modale d'expiration (SEC-05).
            'session' => $request->user() === null ? null : [
                'idleSeconds' => (int) config('session.lifetime') * 60,
                'warningSeconds' => config('medlink.session.warning_seconds'),
            ],
            // Cloche du personnel (PRA-07) : le compteur seulement, la liste est chargée à l'ouverture.
            'notifications' => $this->sharedNotifications($request->user()),
            // Bandeau de maintenance (SEC-09) : affiché à tous, page de connexion comprise.
            'maintenance' => $this->sharedMaintenance(),
        ];
    }

    /** @return array{debut: string, fin: string, message: string}|null La prochaine maintenance annoncée, non annulée et non terminée. */
    private function sharedMaintenance(): ?array
    {
        return Maintenance::annoncees()->orderBy('debut')->first()?->pourAffichage();
    }

    /** @return array{nonLues: int}|null */
    private function sharedNotifications(?User $user): ?array
    {
        $role = $user?->primaryRole();

        return $user === null || $role === null || $role === Role::Patient
            ? null
            : ['nonLues' => $user->unreadNotifications()->count()];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function sharedUser(?User $user): ?array
    {
        if ($user === null) {
            return null;
        }

        $role = $user->primaryRole();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            'role' => $role?->value,
            'roleLabel' => $role?->label(),
            'requiresMfa' => $role?->requiresMfa() ?? false,
        ];
    }
}

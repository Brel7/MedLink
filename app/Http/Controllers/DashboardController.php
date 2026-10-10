<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Tableau de bord d'accueil de chaque espace de rôle. */
class DashboardController extends Controller
{
    /** /dashboard renvoie vers l'espace du rôle de l'utilisateur ; sans rôle, refus. */
    public function redirect(Request $request): RedirectResponse
    {
        $role = $request->user()?->primaryRole();

        abort_if($role === null, 403);

        return to_route($role->homeRoute());
    }

    public function show(Request $request, Role $role): Response
    {
        $patient = $role === Role::Patient ? $request->user()?->patient : null;
        $prochain = $patient?->rendezVous()->confirmes()->futurs()->with('clinique', 'praticien.user')->orderBy('debut')->first();

        return Inertia::render("{$role->value}/dashboard", [
            'displayName' => (string) $request->user()?->name,
            ...($role === Role::Patient ? ['prochainRendezVous' => $prochain === null ? null : [
                'id' => $prochain->id,
                'debut' => $prochain->debut->setTimezone((string) config('medlink.agenda.timezone'))->toIso8601String(),
                'cliniqueNom' => $prochain->clinique->nom,
                'praticienNom' => $prochain->praticien->user->name,
            ]] : []),
        ]);
    }
}

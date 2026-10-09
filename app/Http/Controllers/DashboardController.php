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
        return Inertia::render("{$role->value}/dashboard", [
            'firstName' => strtok((string) $request->user()?->name, ' '),
        ]);
    }
}

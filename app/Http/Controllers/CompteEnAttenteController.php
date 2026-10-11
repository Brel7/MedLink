<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Page d'un compte du personnel qui attend son rôle (spec SP5 R1). */
class CompteEnAttenteController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $role = $request->user()?->primaryRole();

        if ($role !== null) {
            return to_route($role->homeRoute());
        }

        return Inertia::render('security/compte-en-attente');
    }
}

<?php

namespace App\Http\Controllers\Settings;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Profil : identité en lecture seule, changement d'adresse email confirmé par lien (PAT-10),
     * préférence de rappel pour le patient (PAT-09).
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'pendingEmail' => $user?->pending_email,
            'status' => $request->session()->get('status'),
            'rappelsActifs' => $user?->primaryRole() === Role::Patient ? $user->rappels_actifs : null,
        ]);
    }

    /** Rappel par email 24 h avant chaque rendez-vous (PAT-09) : le patient peut le désactiver. */
    public function updateRappels(Request $request): RedirectResponse
    {
        $request->validate(['rappels_actifs' => ['required', 'boolean']]);
        $actifs = $request->boolean('rappels_actifs');

        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['rappels_actifs' => $actifs])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => $actifs ? 'Rappels activés.' : 'Rappels désactivés.']);

        return back();
    }
}

<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Enrôlement obligatoire du second facteur pour le personnel (PRA-01, ADM-01).
 * Une fois le second facteur confirmé, la page présente les codes de secours avant de continuer.
 */
class ForcedMfaController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user === null || ! ($user->primaryRole()?->requiresMfa() ?? false)) {
            return to_route('dashboard');
        }

        return Inertia::render('security/forced-mfa', [
            'enrolled' => $user->two_factor_confirmed_at !== null,
        ]);
    }
}

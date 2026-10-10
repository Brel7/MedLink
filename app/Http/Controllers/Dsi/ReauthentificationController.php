<?php

namespace App\Http\Controllers\Dsi;

use App\Administration\ReauthentificationTotp;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Confirmation par code TOTP avant une action sensible du DSI (DSI-01). */
class ReauthentificationController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('dsi/reauthentification');
    }

    public function store(Request $request, ReauthentificationTotp $reauth): RedirectResponse
    {
        $code = $request->input('code');

        // Un code mal formé est un échec comme un autre : il est journalisé, sans jamais conserver sa valeur.
        if (! $reauth->verifier($request->user(), is_string($code) ? trim($code) : '')) {
            throw ValidationException::withMessages(['code' => 'Code invalide.']);
        }

        return redirect()->intended(route('dsi.dashboard'));
    }
}

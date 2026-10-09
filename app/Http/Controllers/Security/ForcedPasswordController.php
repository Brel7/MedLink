<?php

namespace App\Http\Controllers\Security;

use App\Auth\SessionRevoker;
use App\Concerns\PasswordValidationRules;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Remplacement obligatoire d'un mot de passe temporaire (ADM-02). */
class ForcedPasswordController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request): Response|RedirectResponse
    {
        if (! $request->user()?->must_change_password) {
            return to_route('dashboard');
        }

        return Inertia::render('security/forced-password', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function update(Request $request, SessionRevoker $sessions): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...$this->passwordRules(), 'different:current_password'],
        ]);

        $user = $request->user();
        abort_if($user === null, 403);

        $user->forceFill([
            'password' => $request->string('password')->toString(),
            'must_change_password' => false,
        ])->save();

        $sessions->revokeAll($user, $request->session()->getId());
        audit()->record('account.password_changed', $user, context: ['reason' => 'temporary_password']);

        return to_route('dashboard');
    }
}

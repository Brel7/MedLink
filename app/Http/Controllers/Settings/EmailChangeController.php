<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ConfirmNewEmailNotification;
use App\Notifications\EmailChangedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Changement d'adresse email (PAT-10) : ré-authentification, puis confirmation par un lien envoyé
 * à la nouvelle adresse ; l'ancienne adresse est prévenue une fois le changement effectué.
 */
class EmailChangeController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
        ], ['email.unique' => __('activation.email_unavailable')]);

        $user->forceFill(['pending_email' => $validated['email']])->save();

        $url = URL::temporarySignedRoute('settings.email.confirm', now()->addMinutes(60), [
            'hash' => sha1($validated['email']),
        ]);

        Notification::route('mail', $validated['email'])->notify(new ConfirmNewEmailNotification($url));
        audit()->record('account.email_change_requested', $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Un lien de confirmation a été envoyé à la nouvelle adresse.']);

        return to_route('profile.edit');
    }

    public function confirm(Request $request, string $hash): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null || $user->pending_email === null, 403);
        abort_unless(hash_equals(sha1($user->pending_email), $hash), 403);

        $previous = $user->email;
        $newEmail = $user->pending_email;

        // L'adresse a pu être prise entre la demande et la confirmation (autre compte, activation…).
        try {
            abort_if(User::where('email', $newEmail)->whereKeyNot($user->id)->exists(), 409);

            $user->forceFill([
                'email' => $newEmail,
                'email_verified_at' => now(),
                'pending_email' => null,
            ])->save();
        } catch (UniqueConstraintViolationException|HttpException) {
            $user->forceFill(['pending_email' => null])->save();

            return to_route('security.edit')->withErrors(['email' => __('activation.email_unavailable')]);
        }

        Notification::route('mail', $previous)->notify(new EmailChangedNotification);
        audit()->record('account.email_changed', $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Votre nouvelle adresse email est confirmée.']);

        return to_route('profile.edit');
    }
}

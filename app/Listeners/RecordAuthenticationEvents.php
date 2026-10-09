<?php

namespace App\Listeners;

use App\Auth\LoginAttemptGuard;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/**
 * Connexion réussie : remise à zéro des échecs, horodatage de début de session (durée absolue
 * de 8 h, SEC-05) et journalisation. Déconnexion : journalisation.
 */
class RecordAuthenticationEvents
{
    public function __construct(private readonly LoginAttemptGuard $attempts) {}

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User) {
            return;
        }

        $this->attempts->clear($event->user);
        $event->user->forceFill(['last_login_at' => now()])->save();

        if (request()->hasSession()) {
            request()->session()->put('auth.logged_in_at', now()->getTimestamp());
        }

        audit()->record('auth.login', $event->user);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            audit()->record('auth.logout', $event->user);
        }
    }
}

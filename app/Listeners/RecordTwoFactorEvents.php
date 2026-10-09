<?php

namespace App\Listeners;

use App\Audit\AuditResult;
use App\Auth\LoginAttemptGuard;
use Illuminate\Database\Eloquent\Model;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Journalise le cycle de vie de la double authentification. Un code 2FA erroné compte comme
 * un échec de connexion : 5 échecs verrouillent le compte (CDC §6.1).
 */
class RecordTwoFactorEvents
{
    public function __construct(private readonly LoginAttemptGuard $attempts) {}

    public function handleFailed(TwoFactorAuthenticationFailed $event): void
    {
        $user = $event->user;

        audit()->record('auth.2fa_failed', $user, AuditResult::Failed);
        $this->attempts->registerFailure($user);

        // Compte verrouillé : le challenge en cours est abandonné, il faudra se reconnecter.
        if ($user->fresh()?->isLocked() && request()->hasSession()) {
            request()->session()->forget(['login.id', 'login.remember']);
        }
    }

    public function handleRecoveryCodeReplaced(RecoveryCodeReplaced $event): void
    {
        audit()->record('auth.2fa_recovery_used', $event->user instanceof Model ? $event->user : null);
    }

    public function handleRecoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        audit()->record('account.recovery_codes_regenerated', $event->user);
    }

    public function handleConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        audit()->record('account.2fa_enabled', $event->user);
    }

    public function handleDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        audit()->record('account.2fa_disabled', $event->user);
    }
}

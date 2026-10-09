<?php

namespace App\Auth;

use App\Audit\AuditResult;
use App\Models\User;
use App\Notifications\AccountLockedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Anti force brute par compte (CDC §6.1) : 5 échecs consécutifs verrouillent le compte 15 minutes
 * et préviennent l'utilisateur. Les échecs 2FA et de confirmation de mot de passe passent aussi par ici.
 *
 * Les emails inconnus ont leur propre compteur : après 5 échecs ils reçoivent, eux aussi, le message
 * de verrouillage, pour que ce message ne révèle pas l'existence d'un compte.
 */
class LoginAttemptGuard
{
    public function registerFailure(User $user): void
    {
        // Lecture et écriture atomiques : des requêtes concurrentes ne peuvent pas contourner le seuil.
        $locked = DB::transaction(function () use ($user): bool {
            $fresh = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $attempts = $fresh->failed_login_attempts + 1;

            if ($attempts < config('medlink.lockout.max_attempts')) {
                $fresh->forceFill(['failed_login_attempts' => $attempts])->save();

                return false;
            }

            $fresh->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => now()->addMinutes(config('medlink.lockout.minutes')),
            ])->save();

            return true;
        });

        $user->refresh();

        if (! $locked) {
            return;
        }

        $user->notify(new AccountLockedNotification);

        audit()->record('auth.locked', $user, AuditResult::Denied, [
            'minutes' => config('medlink.lockout.minutes'),
        ]);
    }

    public function clear(User $user): void
    {
        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
    }

    /**
     * Refuse un compte verrouillé, d'après l'état en base (pas une copie en mémoire).
     *
     * @throws ValidationException
     */
    public function ensureNotLocked(User $user): void
    {
        if ($user->fresh()?->isLocked()) {
            throw ValidationException::withMessages(['email' => __('auth.locked')]);
        }
    }

    public function registerUnknownFailure(string $email): void
    {
        RateLimiter::hit($this->unknownKey($email), config('medlink.lockout.minutes') * 60);
    }

    /**
     * @throws ValidationException
     */
    public function ensureUnknownNotLocked(string $email): void
    {
        if (RateLimiter::tooManyAttempts($this->unknownKey($email), config('medlink.lockout.max_attempts'))) {
            throw ValidationException::withMessages(['email' => __('auth.locked')]);
        }
    }

    private function unknownKey(string $email): string
    {
        return 'login-unknown|'.sha1($email);
    }
}

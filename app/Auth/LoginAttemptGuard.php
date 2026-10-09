<?php

namespace App\Auth;

use App\Audit\AuditResult;
use App\Models\User;
use App\Notifications\AccountLockedNotification;
use Illuminate\Validation\ValidationException;

/**
 * Anti force brute par compte (CDC §6.1) : 5 échecs consécutifs verrouillent le compte 15 minutes
 * et préviennent l'utilisateur. Les échecs 2FA passent aussi par ici.
 */
class LoginAttemptGuard
{
    public function registerFailure(User $user): void
    {
        $user->increment('failed_login_attempts');

        if ($user->failed_login_attempts < config('medlink.lockout.max_attempts')) {
            return;
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => now()->addMinutes(config('medlink.lockout.minutes')),
        ])->save();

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
     * @throws ValidationException
     */
    public function ensureNotLocked(User $user): void
    {
        if ($user->isLocked()) {
            throw ValidationException::withMessages(['email' => __('auth.locked')]);
        }
    }
}

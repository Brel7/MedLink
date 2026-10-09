<?php

namespace App\Actions\Fortify;

use App\Auth\LoginAttemptGuard;
use App\Auth\SessionRevoker;
use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(
        private readonly SessionRevoker $sessions,
        private readonly LoginAttemptGuard $attempts,
    ) {}

    /**
     * Réinitialise le mot de passe oublié (PAT-03) : toutes les sessions actives sont révoquées
     * et le verrouillage éventuel est levé.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        $this->sessions->revokeAll($user);
        $this->attempts->clear($user);

        audit()->record('auth.password_reset', $user);
    }
}

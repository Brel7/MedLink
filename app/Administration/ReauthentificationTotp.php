<?php

namespace App\Administration;

use App\Audit\AuditResult;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Throwable;

/**
 * Ré-authentification du DSI (DSI-01, spec SP5 R7) : un code TOTP valable 5 minutes pour enchaîner les
 * actions sensibles. Le pas de temps accepté est mémorisé, si bien qu'un code ne sert qu'une fois (anti-rejeu).
 */
final class ReauthentificationTotp
{
    public const SESSION = 'reauth.totp_at';

    public function __construct(private readonly Google2FA $google2fa) {}

    public function verifier(User $user, string $code): bool
    {
        $secret = $this->secret($user);
        $cle = "reauth-totp:{$user->id}";

        $pas = $secret !== null && preg_match('/^[0-9]{6}$/', $code) === 1
            ? $this->google2fa->verifyKeyNewer($secret, $code, Cache::get($cle), 1)
            : false;

        if ($pas === false) {
            audit()->record('reauth.failed', $user, AuditResult::Denied, ['user_id' => $user->id]);

            return false;
        }

        // Sans pas précédent, la bibliothèque renvoie true : on mémorise alors le pas courant.
        Cache::put($cle, $pas === true ? $this->google2fa->getTimestamp() : $pas, now()->addMinutes(10));
        session([self::SESSION => now()->getTimestamp()]);
        audit()->record('reauth.succeeded', $user, context: ['user_id' => $user->id]);

        return true;
    }

    public function valide(): bool
    {
        $depuis = session(self::SESSION);

        return is_int($depuis)
            && now()->getTimestamp() - $depuis < (int) config('medlink.administration.reauth_minutes') * 60;
    }

    private function secret(User $user): ?string
    {
        if (! is_string($user->two_factor_secret) || $user->two_factor_secret === '') {
            return null;
        }

        try {
            $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
        } catch (Throwable) {
            return null;
        }

        return is_string($secret) ? $secret : null;
    }
}

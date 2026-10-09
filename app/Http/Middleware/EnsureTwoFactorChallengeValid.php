<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un challenge 2FA en attente n'est valable que 5 minutes, et seulement si le compte n'a été ni
 * verrouillé ni désactivé entre-temps : un challenge ouvert avant un verrouillage ne doit pas
 * permettre de continuer à deviner des codes.
 */
class EnsureTwoFactorChallengeValid
{
    private const TTL_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('two-factor.login', 'two-factor.login.store') || ! $request->session()->has('login.id')) {
            return $next($request);
        }

        $user = User::find((int) $request->session()->get('login.id'));
        $startedAt = $request->session()->get('login.challenge_started_at');
        $expired = ! is_int($startedAt) || now()->getTimestamp() - $startedAt > self::TTL_SECONDS;

        if ($user !== null && ! $expired && ! $user->isLocked() && $user->status !== UserStatus::Disabled) {
            return $next($request);
        }

        $request->session()->forget(['login.id', 'login.remember', 'login.challenge_started_at']);

        return redirect()->route('login')->withErrors([
            'email' => $user?->isLocked() ? __('auth.locked') : __('auth.session_expired'),
        ]);
    }
}

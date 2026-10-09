<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * MFA obligatoire pour le personnel (PRA-01, ADM-01, DSI) :
 * - tant que le second facteur n'est pas confirmé, seul l'enrôlement est accessible ;
 * - le second facteur ne peut pas être désactivé par un membre du personnel.
 */
class EnforceMfaPolicy
{
    /** Routes utiles à l'enrôlement, accessibles avant la confirmation du second facteur. */
    private const ENROLLMENT_ROUTES = [
        'security.mfa.forced',
        'security.password.forced',
        'security.password.forced.update',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'verification.*',
        'logout',
        'session.ping',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! ($user->primaryRole()?->requiresMfa() ?? false)) {
            return $next($request);
        }

        abort_if($request->routeIs('two-factor.disable'), 403, 'La double authentification est obligatoire pour le personnel.');

        if ($user->two_factor_confirmed_at === null && ! $request->routeIs(...self::ENROLLMENT_ROUTES)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Double authentification requise.'], 403)
                : redirect()->route('security.mfa.forced');
        }

        return $next($request);
    }
}

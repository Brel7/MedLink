<?php

namespace App\Http\Middleware;

use App\Audit\AuditResult;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Durée absolue de session de 8 heures (SEC-05), même si l'utilisateur reste actif.
 * L'expiration après 15 minutes d'inactivité est assurée par SESSION_LIFETIME.
 */
class EnforceSessionLifetime
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();
        $startedAt = $session->get('auth.logged_in_at');

        if (! is_int($startedAt)) {
            $session->put('auth.logged_in_at', now()->getTimestamp());

            return $next($request);
        }

        if (now()->getTimestamp() - $startedAt <= config('medlink.session.absolute_hours') * 3600) {
            return $next($request);
        }

        audit()->record('auth.session_expired', $user, AuditResult::Success, ['reason' => 'absolute']);

        Auth::guard('web')->logout();
        $session->invalidate();
        $session->regenerateToken();

        return redirect()->route('login')->with('status', __('auth.session_expired'));
    }
}

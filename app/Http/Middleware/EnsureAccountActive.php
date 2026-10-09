<?php

namespace App\Http\Middleware;

use App\Audit\AuditResult;
use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Un compte désactivé (RG-07) perd immédiatement l'accès, même avec une session ouverte. */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->status === UserStatus::Disabled) {
            audit()->record('auth.logout_disabled', $user, AuditResult::Denied);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        return $next($request);
    }
}

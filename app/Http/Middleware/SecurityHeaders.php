<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité HTTP (SEC-04) : CSP stricte à nonce pour les scripts,
 * anti-clickjacking, anti-sniffing, et HSTS en production.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        $headers = [
            'Content-Security-Policy' => $this->contentSecurityPolicy(Vite::cspNonce()),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if (app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    private function contentSecurityPolicy(?string $nonce): string
    {
        $dev = $this->viteDevServerOrigins();

        // 'unsafe-inline' sur les styles : écart accepté (styles en ligne de Radix/shadcn), voir la spec §5.3.
        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", ...$dev],
            'style-src' => ["'self'", "'unsafe-inline'", ...$dev],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'", ...$dev],
            'connect-src' => ["'self'", ...$dev],
            'object-src' => ["'none'"],
            'frame-ancestors' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $name) => $name.' '.implode(' ', $sources))
            ->implode('; ');
    }

    /**
     * Origines du serveur Vite (HMR) en développement local uniquement.
     *
     * @return list<string>
     */
    private function viteDevServerOrigins(): array
    {
        $hot = public_path('hot');

        if (! app()->isLocal() || ! is_file($hot)) {
            return [];
        }

        $origin = rtrim(trim((string) file_get_contents($hot)), '/');

        return [$origin, preg_replace('#^http#', 'ws', $origin) ?? $origin];
    }
}

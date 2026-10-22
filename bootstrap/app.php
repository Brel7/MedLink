<?php

use App\Audit\AuditResult;
use App\Http\Middleware\EnforceMfaPolicy;
use App\Http\Middleware\EnforceSessionLifetime;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureHasRole;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureTwoFactorChallengeValid;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireTotpReauth;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleSensitiveFlows;
use App\Http\Middleware\TrustProxies;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies as FrameworkTrustProxies;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Seul l'hôte d'APP_URL est accepté (hors local et hors tests) : un Host ou un X-Forwarded-Host forgé ne
        // choisit pas l'hôte des liens envoyés par email, et reçoit 400.
        $middleware->trustHosts(
            at: fn () => ['^'.preg_quote((string) parse_url((string) config('app.url'), PHP_URL_HOST)).'$'],
            subdomains: false,
        );

        // Proxys inverses qui terminent le TLS (tunnel de démonstration, WAF en recette) : la liste est lue
        // à chaque requête dans trustedproxy.proxies, que le middleware du framework ignore.
        $middleware->replace(FrameworkTrustProxies::class, TrustProxies::class);

        $middleware->append(SecurityHeaders::class);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'reauth.totp' => RequireTotpReauth::class,
        ]);

        // Garde-fous appliqués à toutes les requêtes web, y compris les routes de Fortify.
        $middleware->web(append: [
            EnsureAccountActive::class,
            EnforceSessionLifetime::class,
            EnsureTwoFactorChallengeValid::class,
            ThrottleSensitiveFlows::class,
            EnsurePasswordChanged::class,
            EnsureHasRole::class,
            EnforceMfaPolicy::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Tout refus d'accès est journalisé (SEC-01, SEC-06), puis rendu normalement.
        $exceptions->render(function (Throwable $e, Request $request) {
            $denied = $e instanceof AuthorizationException
                || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 403);

            if ($denied && $request->user() !== null) {
                audit()->record('access.denied', null, AuditResult::Denied, [
                    'path' => $request->path(),
                    'method' => $request->method(),
                    'route' => $request->route()?->getName(),
                ]);
            }

            return null;
        });

        // Pages d'erreur MedLink, sans détail technique, hors mode debug.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if (config('app.debug') || $request->expectsJson()
                || ! in_array($status, [403, 404, 413, 419, 422, 429, 500, 503], true)) {
                return $response;
            }

            return Inertia::render('errors/error-page', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();

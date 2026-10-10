<?php

use App\Enums\Role;
use App\Http\PublicRoutes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Garde-fou (SEC-01) : toute route non déclarée publique exige une authentification, tout
 * espace de rôle exige ce rôle, et toute écriture de rendez-vous passe par le limiteur de débit.
 * Une route ajoutée sans protection fait échouer ce test.
 */
function applicationRoutes(): Collection
{
    return collect(Route::getRoutes()->getRoutes())
        ->reject(fn ($route) => preg_match('#^(_ignition|_boost|_inertia|storage|up$|sanctum)#', $route->uri()));
}

it('protects every non-public route with authentication', function () {
    $unprotected = applicationRoutes()
        ->reject(fn ($route) => in_array($route->getName(), PublicRoutes::NAMES, true))
        ->reject(fn ($route) => collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'auth')))
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri().' ('.($route->getName() ?? 'sans nom').')')
        ->values()
        ->all();

    expect($unprotected)->toBe([]);
});

it('requires the matching role on every role space', function () {
    foreach (Role::cases() as $role) {
        $routes = applicationRoutes()->filter(fn ($route) => $route->uri() === $role->value || str_starts_with($route->uri(), $role->value.'/'));

        expect($routes)->not->toBeEmpty();

        foreach ($routes as $route) {
            expect($route->gatherMiddleware())->toContain("role:{$role->value}");
        }
    }
});

it('rate-limits every appointment write, whatever the role', function () {
    $ecritures = applicationRoutes()
        ->filter(fn ($route) => str_contains((string) $route->getName(), 'rendez-vous.'))
        ->filter(fn ($route) => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []);

    $sansLimiteur = $ecritures
        ->reject(fn ($route) => in_array('throttle:rendez-vous', $route->gatherMiddleware(), true))
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($ecritures)->not->toBeEmpty()
        ->and($sansLimiteur)->toBe([]);
});

it('keeps the public route list honest', function () {
    $names = applicationRoutes()->map->getName()->filter()->all();

    foreach (PublicRoutes::NAMES as $name) {
        expect($names)->toContain($name);
    }
});

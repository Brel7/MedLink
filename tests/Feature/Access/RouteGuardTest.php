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

it('requires a limiter on every medical record write', function () {
    $ecritures = applicationRoutes()
        ->filter(fn ($route) => preg_match('/\.(comptes-rendus|documents)\./', (string) $route->getName()) === 1)
        ->filter(fn ($route) => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []);

    $sansLimiteur = $ecritures
        ->reject(fn ($route) => array_intersect(['throttle:dossier', 'throttle:documents'], $route->gatherMiddleware()) !== [])
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($ecritures)->not->toBeEmpty()
        ->and($sansLimiteur)->toBe([]);
});

it('never exposes the private documents directory', function (string $methode, string $adresse) {
    $this->call($methode, $adresse)->assertNotFound();
})->with([
    ['GET', '/storage/app/private/documents/0b6c1a9e-3f7d-4c2a-9e8b-5d4f3a2b1c0d.bin'],
    ['GET', '/storage/documents/0b6c1a9e-3f7d-4c2a-9e8b-5d4f3a2b1c0d.bin'],
    ['PUT', '/storage/documents/0b6c1a9e-3f7d-4c2a-9e8b-5d4f3a2b1c0d.bin'],
    ['GET', '/documents/0b6c1a9e-3f7d-4c2a-9e8b-5d4f3a2b1c0d.bin'],
]);

it('keeps the public route list honest', function () {
    $names = applicationRoutes()->map->getName()->filter()->all();

    foreach (PublicRoutes::NAMES as $name) {
        expect($names)->toContain($name);
    }
});

it('requires a back-office limiter on every admin and DSI write', function () {
    $ecritures = applicationRoutes()
        ->filter(fn ($route) => preg_match('/^(administratif\.comptes\.|administratif\.dossiers\.|dsi\.)/', (string) $route->getName()) === 1)
        ->filter(fn ($route) => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== []);

    $sansLimiteur = $ecritures
        ->reject(fn ($route) => array_intersect(['throttle:administration', 'throttle:reauth', 'throttle:exports'], $route->gatherMiddleware()) !== [])
        ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($ecritures)->not->toBeEmpty()
        ->and($sansLimiteur)->toBe([]);
});

// Tout identifiant de route est contraint : une valeur hors format répond 404 sans atteindre la base.
it('constrains every route parameter', function () {
    // Paramètres non numériques des paquets d'authentification, contrôlés par eux-mêmes ; le lien de
    // vérification d'email de Fortify est déclaré avant les contraintes globales, mais il est signé.
    $exemptes = ['token', 'hash', 'path'];

    $libres = applicationRoutes()
        ->reject(fn ($route) => $route->getName() === 'verification.verify')
        ->flatMap(fn ($route) => collect($route->parameterNames())
            ->reject(fn (string $nom) => in_array($nom, $exemptes, true) || isset($route->wheres[$nom]))
            ->map(fn (string $nom) => $route->uri()." {{$nom}}"))
        ->values()
        ->all();

    expect($libres)->toBe([]);
});

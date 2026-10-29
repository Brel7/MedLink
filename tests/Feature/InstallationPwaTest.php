<?php

/**
 * Installation sur téléphone (PWA) : le manifeste et ses icônes doivent rester conformes à ce qu'exige
 * Chrome sous Android, sans quoi l'application cesse silencieusement d'être installable.
 */
it('declares an installable manifest with both icon sizes', function () {
    $manifeste = json_decode(
        (string) file_get_contents(public_path('manifest.json')),
        true,
        flags: JSON_THROW_ON_ERROR
    );

    expect($manifeste['start_url'])->toBe('/')
        ->and($manifeste['display'])->toBe('standalone')
        ->and(array_column($manifeste['icons'], 'sizes'))->toContain('192x192', '512x512');

    foreach ($manifeste['icons'] as $icone) {
        expect(public_path(ltrim((string) $icone['src'], '/')))->toBeReadableFile();
    }
});

it('serves a service worker and its offline page', function () {
    expect(public_path('sw.js'))->toBeReadableFile()
        ->and(public_path('hors-ligne.html'))->toBeReadableFile()
        ->and((string) file_get_contents(public_path('sw.js')))->toContain('/hors-ligne.html');
});

it('links the manifest from the page', function () {
    $this->get('/')->assertOk()->assertSee('rel="manifest"', false);
});

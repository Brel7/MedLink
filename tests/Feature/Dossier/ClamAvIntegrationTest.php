<?php

use App\Dossier\Antivirus;

/**
 * Le vrai service clamd (docker compose up -d clamav) : lancé à part avec
 * php artisan test --group=clamav, exclu de composer test pour ne pas dépendre du conteneur.
 */
it('detects the EICAR test file with the real clamd', function () {
    $eicar = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    expect(app(Antivirus::class)->analyser($eicar))->toContain('Eicar');
})->group('clamav');

it('lets a harmless file through the real clamd', function () {
    expect(app(Antivirus::class)->analyser('%PDF-1.4 compte rendu anodin'))->toBeNull();
})->group('clamav');

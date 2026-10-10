<?php

use App\Dossier\ClamAvAntivirus;

/**
 * Le vrai service clamd (docker compose up -d clamav) : lancé à part avec
 * php artisan test --group=clamav, exclu de composer test pour ne pas dépendre du conteneur.
 * Le client est construit ici : les autres tests utilisent le faux antivirus (Tests\TestCase).
 */
function vraiClamAv(): ClamAvAntivirus
{
    return new ClamAvAntivirus(
        (string) config('medlink.dossier.clamav.hote'),
        (int) config('medlink.dossier.clamav.port'),
        (int) config('medlink.dossier.clamav.delai_secondes'),
    );
}

it('detects the EICAR test file with the real clamd', function () {
    $eicar = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    expect(vraiClamAv()->analyser($eicar))->toContain('Eicar');
})->group('clamav');

it('lets a harmless file through the real clamd', function () {
    expect(vraiClamAv()->analyser('%PDF-1.4 compte rendu anodin'))->toBeNull();
})->group('clamav');

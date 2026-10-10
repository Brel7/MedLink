<?php

use App\Dossier\AntivirusIndisponible;
use App\Dossier\ClamAvAntivirus;

/**
 * Client clamd (PRA-06) contre un faux serveur local : réponses OK et FOUND, serveur absent ou muet,
 * découpage du flux INSTREAM en morceaux de 64 Kio.
 */
function fauxClamd(string $mode): array
{
    $journal = tempnam(sys_get_temp_dir(), 'clamd');
    $processus = proc_open(
        [PHP_BINARY, dirname(__DIR__, 2).'/Support/faux-clamd.php', $mode, $journal],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $tubes,
    );
    $port = (int) trim((string) fgets($tubes[1]));

    return [$port, $journal, $processus];
}

function clientClamAv(int $port, int $delai = 30): ClamAvAntivirus
{
    return new ClamAvAntivirus('127.0.0.1', $port, $delai);
}

it('reports a clean file as null', function () {
    [$port, , $processus] = fauxClamd('ok');

    expect(clientClamAv($port)->analyser('contenu anodin'))->toBeNull();
    proc_close($processus);
});

it('returns the signature name of an infected file', function () {
    [$port, , $processus] = fauxClamd('found');

    expect(clientClamAv($port)->analyser('X5O!P%@AP'))->toBe('Eicar-Test-Signature');
    proc_close($processus);
});

it('streams the file in 64 KiB chunks', function () {
    [$port, $journal, $processus] = fauxClamd('ok');

    clientClamAv($port)->analyser(str_repeat('a', 150 * 1024));
    proc_close($processus);

    expect(file_get_contents($journal))->toBe('3');
});

it('fails closed when clamd is unreachable', function () {
    $libre = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) explode(':', stream_socket_get_name($libre, false))[1];
    fclose($libre);

    clientClamAv($port)->analyser('contenu');
})->throws(AntivirusIndisponible::class);

it('gives up on a silent clamd after the timeout', function () {
    [$port, , $processus] = fauxClamd('muet');
    $debut = microtime(true);

    try {
        clientClamAv($port, 1)->analyser('contenu');
        $this->fail('Une analyse sans réponse doit échouer.');
    } catch (AntivirusIndisponible) {
        expect(microtime(true) - $debut)->toBeLessThan(3);
    } finally {
        proc_terminate($processus);
    }
});

it('answers the supervision ping when clamd is up', function () {
    [$port, , $processus] = fauxClamd('ok');

    expect(clientClamAv($port)->disponible())->toBeTrue();
    proc_close($processus);
});

it('reports clamd down when it is unreachable or silent', function () {
    $libre = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) explode(':', stream_socket_get_name($libre, false))[1];
    fclose($libre);
    expect(clientClamAv($port)->disponible())->toBeFalse();

    [$port, , $processus] = fauxClamd('muet');
    expect(clientClamAv($port, 1)->disponible())->toBeFalse();
    proc_terminate($processus);
});

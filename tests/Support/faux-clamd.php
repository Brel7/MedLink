<?php

/*
 * Faux serveur clamd pour les tests du client ClamAV : écoute sur un port libre, l'annonce sur sa
 * sortie standard, accepte une connexion, lit le flux INSTREAM et répond selon le mode :
 *   ok     → « stream: OK »
 *   found  → « stream: Eicar-Test-Signature FOUND »
 *   muet   → ne répond jamais (délai dépassé côté client)
 * À la commande zPING, il répond « PONG » (sauf en mode muet).
 * Le nombre de morceaux reçus est écrit dans le fichier passé en second argument.
 */

[$script, $mode, $journal] = $argv + [null, 'ok', '/dev/null'];

$serveur = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr) or exit(1);
fwrite(STDOUT, explode(':', stream_socket_get_name($serveur, false))[1].PHP_EOL);
fflush(STDOUT);

$client = stream_socket_accept($serveur, 10) or exit(1);
$commande = fread($client, 10);
$morceaux = 0;

if ($commande === "zPING\0") {
    $mode === 'muet' ? sleep(5) : fwrite($client, "PONG\0");
    fclose($client);
    exit(0);
}

while ($commande === "zINSTREAM\0") {
    $entete = stream_get_contents($client, 4);
    if ($entete === false || strlen($entete) < 4) {
        break;
    }
    $longueur = unpack('N', $entete)[1];
    if ($longueur === 0) {
        break;
    }
    stream_get_contents($client, $longueur);
    $morceaux++;
}

file_put_contents($journal, (string) $morceaux);

match ($mode) {
    'found' => fwrite($client, "stream: Eicar-Test-Signature FOUND\0"),
    'muet' => sleep(5),
    default => fwrite($client, "stream: OK\0"),
};

fclose($client);

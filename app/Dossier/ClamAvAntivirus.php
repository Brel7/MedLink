<?php

namespace App\Dossier;

/**
 * Client clamd (protocole INSTREAM sur TCP) : le fichier est envoyé en morceaux de 64 Kio précédés de
 * leur longueur, puis une longueur nulle ; clamd répond « stream: OK » ou « stream: <nom> FOUND ».
 * Tout le reste (refus de connexion, délai dépassé, réponse inattendue) rend l'antivirus indisponible.
 */
class ClamAvAntivirus implements Antivirus
{
    private const MORCEAU = 65536;

    public function __construct(
        private readonly string $hote,
        private readonly int $port,
        private readonly int $delaiSecondes,
    ) {}

    public function analyser(string $contenu): ?string
    {
        $flux = @stream_socket_client("tcp://{$this->hote}:{$this->port}", $errno, $errstr, $this->delaiSecondes);
        if ($flux === false) {
            throw new AntivirusIndisponible("clamd injoignable ({$errstr})");
        }

        try {
            stream_set_timeout($flux, $this->delaiSecondes);
            $this->ecrire($flux, "zINSTREAM\0");
            foreach (str_split($contenu, self::MORCEAU) as $morceau) {
                $this->ecrire($flux, pack('N', strlen($morceau)).$morceau);
            }
            $this->ecrire($flux, pack('N', 0));

            $reponse = stream_get_contents($flux);
            if (stream_get_meta_data($flux)['timed_out'] || $reponse === false) {
                throw new AntivirusIndisponible('clamd n’a pas répondu à temps');
            }
        } finally {
            fclose($flux);
        }

        $reponse = trim($reponse, "\0\r\n ");
        if ($reponse === 'stream: OK') {
            return null;
        }
        if (preg_match('/^stream: (.+) FOUND$/', $reponse, $trouve) === 1) {
            return $trouve[1];
        }

        throw new AntivirusIndisponible('réponse clamd inattendue');
    }

    /** @param resource $flux */
    private function ecrire($flux, string $donnees): void
    {
        if (@fwrite($flux, $donnees) !== strlen($donnees)) {
            throw new AntivirusIndisponible('envoi à clamd interrompu');
        }
    }

    /** Commande PING de clamd : « PONG » attendu dans le délai, sinon le service est considéré arrêté. */
    public function disponible(): bool
    {
        $flux = @stream_socket_client("tcp://{$this->hote}:{$this->port}", $errno, $errstr, $this->delaiSecondes);
        if ($flux === false) {
            return false;
        }

        try {
            stream_set_timeout($flux, $this->delaiSecondes);
            if (@fwrite($flux, "zPING\0") !== 6) {
                return false;
            }
            $reponse = stream_get_contents($flux);

            return ! stream_get_meta_data($flux)['timed_out'] && is_string($reponse) && trim($reponse, "\0\r\n ") === 'PONG';
        } finally {
            fclose($flux);
        }
    }
}

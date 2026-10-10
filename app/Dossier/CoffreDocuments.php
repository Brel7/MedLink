<?php

namespace App\Dossier;

use App\Models\Document;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Fichiers des documents chiffrés sur le disque privé (SEC-02) : AES-256-GCM avec la clé dédiée
 * MEDLINK_FILES_KEY, jamais APP_KEY. Les clés précédentes servent à relire après une rotation ;
 * l'empreinte SHA-256 du clair est vérifiée à chaque lecture.
 */
class CoffreDocuments
{
    private const CHIFFREMENT = 'aes-256-gcm';

    private readonly Encrypter $chiffreur;

    private readonly string $cleCourante;

    public function __construct()
    {
        $cle = config('medlink.dossier.cle_fichiers');
        if (! is_string($cle) || $cle === '') {
            throw new RuntimeException('MEDLINK_FILES_KEY est absente : les documents ne peuvent pas être chiffrés.');
        }
        if ($cle === config('app.key')) {
            throw new RuntimeException('MEDLINK_FILES_KEY doit être distincte de APP_KEY.');
        }

        /** @var list<string> $precedentes */
        $precedentes = config('medlink.dossier.cles_precedentes', []);
        $this->cleCourante = $this->decoder($cle);
        $this->chiffreur = (new Encrypter($this->cleCourante, self::CHIFFREMENT))
            ->previousKeys(array_map($this->decoder(...), $precedentes));
    }

    /**
     * Chiffre le contenu et l'écrit sous un nom aléatoire ; renvoie le chemin relatif au disque.
     *
     * @throws StockageIndisponible si le disque refuse l'écriture (le disque ne lève pas d'exception lui-même)
     */
    public function ecrire(string $contenu): string
    {
        $chemin = 'documents/'.Str::uuid().'.bin';
        if (! $this->disque()->put($chemin, $this->chiffreur->encrypt($contenu, false))) {
            throw new StockageIndisponible('écriture du fichier chiffré impossible');
        }

        return $chemin;
    }

    /** @throws DocumentAltere */
    public function lire(Document $document): string
    {
        $chiffre = $this->disque()->get($document->chemin);
        if ($chiffre === null) {
            throw new DocumentAltere("fichier du document {$document->id} introuvable");
        }

        try {
            $contenu = $this->chiffreur->decrypt($chiffre, false);
        } catch (DecryptException) {
            throw new DocumentAltere("fichier du document {$document->id} indéchiffrable");
        }

        if (! is_string($contenu) || ! hash_equals($document->empreinte, hash('sha256', $contenu))) {
            throw new DocumentAltere("empreinte du document {$document->id} différente");
        }

        return $contenu;
    }

    /**
     * Réécrit le fichier avec la clé courante. L'ancien n'est remplacé qu'une fois le nouveau écrit, relu
     * avec la seule clé courante et vérifié par son empreinte : un échec laisse l'ancien fichier intact.
     *
     * @throws DocumentAltere si le fichier actuel est absent ou altéré
     * @throws StockageIndisponible si le nouveau fichier ne peut pas être écrit, relu ou mis en place
     */
    public function rechiffrer(Document $document): void
    {
        $temporaire = $document->chemin.'.tmp';
        $disque = $this->disque();

        try {
            if (! $disque->put($temporaire, $this->chiffreur->encrypt($this->lire($document), false))) {
                throw new StockageIndisponible("écriture du nouveau fichier du document {$document->id} impossible");
            }
            $relu = (string) $disque->get($temporaire);
            try {
                $clair = (new Encrypter($this->cleCourante, self::CHIFFREMENT))->decrypt($relu, false);
            } catch (DecryptException) {
                $clair = null;
            }
            if (! is_string($clair) || ! hash_equals($document->empreinte, hash('sha256', $clair))) {
                throw new StockageIndisponible("nouveau fichier du document {$document->id} incomplet");
            }
            if (! $disque->move($temporaire, $document->chemin)) {
                throw new StockageIndisponible("remplacement du fichier du document {$document->id} impossible");
            }
        } finally {
            if ($disque->exists($temporaire)) {
                $disque->delete($temporaire);
            }
        }
    }

    /** Clé au format de APP_KEY (« base64:… ») ; les espaces autour, fréquents dans une liste, sont ignorés. */
    private function decoder(string $cle): string
    {
        $cle = trim($cle);

        return str_starts_with($cle, 'base64:') ? (string) base64_decode(substr($cle, 7), true) : $cle;
    }

    private function disque(): Filesystem
    {
        return Storage::disk('local');
    }
}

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
        $this->chiffreur = (new Encrypter($this->decoder($cle), self::CHIFFREMENT))
            ->previousKeys(array_map($this->decoder(...), $precedentes));
    }

    /** Chiffre le contenu et l'écrit sous un nom aléatoire ; renvoie le chemin relatif au disque. */
    public function ecrire(string $contenu): string
    {
        $chemin = 'documents/'.Str::uuid().'.bin';
        $this->disque()->put($chemin, $this->chiffreur->encrypt($contenu, false));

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

    /** Réécrit le fichier avec la clé courante ; l'ancien n'est remplacé qu'une fois le nouveau écrit. */
    public function rechiffrer(Document $document): void
    {
        $temporaire = $document->chemin.'.tmp';
        $this->disque()->put($temporaire, $this->chiffreur->encrypt($this->lire($document), false));
        $this->disque()->move($temporaire, $document->chemin);
    }

    private function decoder(string $cle): string
    {
        return str_starts_with($cle, 'base64:') ? (string) base64_decode(substr($cle, 7), true) : $cle;
    }

    private function disque(): Filesystem
    {
        return Storage::disk('local');
    }
}

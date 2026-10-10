<?php

use App\Dossier\CoffreDocuments;
use App\Dossier\DocumentAltere;
use App\Models\Document;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Storage;

/** SEC-02 : fichiers chiffrés sur disque (AES-256-GCM) avec une clé dédiée, distincte de APP_KEY. */
beforeEach(function () {
    Storage::fake('local');
    $this->clair = "%PDF-1.4\nCompte rendu de biologie : glycémie 0,95 g/L";
    $this->deposer = function (): Document {
        $chemin = app(CoffreDocuments::class)->ecrire($this->clair);

        return Document::factory()->create(['chemin' => $chemin, 'empreinte' => hash('sha256', $this->clair), 'taille' => strlen($this->clair)]);
    };
    $this->tourner = function (): void {
        config([
            'medlink.dossier.cles_precedentes' => [config('medlink.dossier.cle_fichiers')],
            'medlink.dossier.cle_fichiers' => 'base64:'.base64_encode(Encrypter::generateKey('aes-256-gcm')),
        ]);
    };
});

it('stores the file encrypted under a random name', function () {
    $document = ($this->deposer)();

    expect($document->chemin)->toMatch('#^documents/[0-9a-f-]{36}\.bin$#');
    expect(Storage::disk('local')->get($document->chemin))->not->toContain('%PDF-')->not->toContain('glycémie');
});

it('reads back the exact content', function () {
    expect(app(CoffreDocuments::class)->lire(($this->deposer)()))->toBe($this->clair);
});

it('still reads a file written with a previous key after a rotation', function () {
    $document = ($this->deposer)();
    ($this->tourner)();

    expect(app(CoffreDocuments::class)->lire($document))->toBe($this->clair);
});

it('rewrites a file with the current key', function () {
    $document = ($this->deposer)();
    ($this->tourner)();

    app(CoffreDocuments::class)->rechiffrer($document);
    config(['medlink.dossier.cles_precedentes' => []]);

    expect(app(CoffreDocuments::class)->lire($document))->toBe($this->clair)
        ->and(Storage::disk('local')->allFiles('documents'))->toBe([$document->chemin]);
});

it('refuses a file altered on disk', function () {
    $document = ($this->deposer)();
    $brut = (string) Storage::disk('local')->get($document->chemin);
    $milieu = intdiv(strlen($brut), 2);
    Storage::disk('local')->put($document->chemin, substr_replace($brut, $brut[$milieu] === 'A' ? 'B' : 'A', $milieu, 1));

    app(CoffreDocuments::class)->lire($document);
})->throws(DocumentAltere::class);

it('refuses a file whose fingerprint does not match', function () {
    $document = ($this->deposer)();
    $document->update(['empreinte' => hash('sha256', 'autre contenu')]);

    app(CoffreDocuments::class)->lire($document);
})->throws(DocumentAltere::class);

it('refuses a missing file', function () {
    $document = ($this->deposer)();
    Storage::disk('local')->delete($document->chemin);

    app(CoffreDocuments::class)->lire($document);
})->throws(DocumentAltere::class);

it('refuses to start without a dedicated key', function () {
    config(['medlink.dossier.cle_fichiers' => null]);

    app(CoffreDocuments::class);
})->throws(RuntimeException::class, 'MEDLINK_FILES_KEY');

it('refuses to reuse the application key for the files', function () {
    config(['medlink.dossier.cle_fichiers' => config('app.key')]);

    app(CoffreDocuments::class);
})->throws(RuntimeException::class, 'APP_KEY');

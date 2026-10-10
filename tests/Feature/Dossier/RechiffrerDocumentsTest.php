<?php

use App\Dossier\CoffreDocuments;
use App\Dossier\DocumentAltere;
use App\Models\Document;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Storage;

/** SEC-02 : rotation de la clé des fichiers, documents retirés compris. */
beforeEach(function () {
    Storage::fake('local');
    $this->ancienne = config('medlink.dossier.cle_fichiers');
    $this->nouvelle = 'base64:'.base64_encode(Encrypter::generateKey('aes-256-gcm'));
    $this->creer = function (string $contenu, array $etat = []): Document {
        return Document::factory()->create([
            'chemin' => app(CoffreDocuments::class)->ecrire($contenu),
            'empreinte' => hash('sha256', $contenu),
            'taille' => strlen($contenu),
            ...$etat,
        ]);
    };
    $this->tourner = fn () => config([
        'medlink.dossier.cle_fichiers' => $this->nouvelle,
        'medlink.dossier.cles_precedentes' => [$this->ancienne],
    ]);
});

it('rewrites every file with the new key, withdrawn ones included', function () {
    $documents = collect([
        ($this->creer)("%PDF-1.4\nun"),
        ($this->creer)("%PDF-1.4\ndeux", ['publie_le' => now()]),
        ($this->creer)("%PDF-1.4\ntrois", ['publie_le' => now()->subDay(), 'retire_le' => now(), 'retire_par_user_id' => User::factory()]),
    ]);
    $empreintes = $documents->pluck('empreinte', 'id')->all();
    ($this->tourner)();

    $this->artisan('documents:rechiffrer')
        ->expectsOutput('3 document(s) rechiffré(s).')
        ->assertExitCode(0);

    config(['medlink.dossier.cles_precedentes' => []]);
    foreach ($documents as $document) {
        expect(app(CoffreDocuments::class)->lire($document))->toStartWith('%PDF-1.4');
    }
    expect(Document::pluck('empreinte', 'id')->all())->toBe($empreintes);

    config(['medlink.dossier.cle_fichiers' => $this->ancienne]);
    expect(fn () => app(CoffreDocuments::class)->lire($documents->first()))->toThrow(DocumentAltere::class);
});

it('reports an altered file and goes on with the others', function () {
    $sains = [($this->creer)("%PDF-1.4\nun"), ($this->creer)("%PDF-1.4\ndeux")];
    $altere = ($this->creer)("%PDF-1.4\ntrois");
    Storage::disk('local')->put($altere->chemin, 'illisible');
    ($this->tourner)();

    $this->artisan('documents:rechiffrer')
        ->expectsOutput('2 document(s) rechiffré(s).')
        ->expectsOutputToContain((string) $altere->id)
        ->assertExitCode(1);

    config(['medlink.dossier.cles_precedentes' => []]);
    foreach ($sains as $document) {
        expect(app(CoffreDocuments::class)->lire($document))->toStartWith('%PDF-1.4');
    }
});

<?php

use App\Dossier\CoffreDocuments;
use App\Dossier\DepotDocument;
use App\Enums\Role;
use App\Enums\TypeDocument;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Patient;
use App\Models\RendezVous;
use Database\Seeders\RoleSeeder;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** Points retenus par la relecture indépendante du sous-projet 4, chacun reproduit avant correction. */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
    RendezVous::factory()->create(['patient_id' => $this->patient->id, 'praticien_id' => $this->medecin->praticien->id]);
    $this->pdf = "%PDF-1.4\nrésultat";
    $this->creer = fn (): Document => Document::factory()->publie()->create([
        'patient_id' => $this->patient->id,
        'praticien_id' => $this->medecin->praticien->id,
        'chemin' => app(CoffreDocuments::class)->ecrire($this->pdf),
        'empreinte' => hash('sha256', $this->pdf),
        'taille' => strlen($this->pdf),
    ]);
    // Répertoire des documents rendu non inscriptible (disque plein, mauvais propriétaire…).
    $this->verrouiller = function (): void {
        Storage::disk('local')->makeDirectory('documents');
        chmod(Storage::disk('local')->path('documents'), 0555);
    };
});

afterEach(function () {
    @chmod(Storage::disk('local')->path('documents'), 0755);
});

it('refuses a deposit whose file cannot be written, without creating the document', function () {
    ($this->verrouiller)();
    $this->actingAs($this->medecin);

    expect(fn () => app(DepotDocument::class)->deposer(
        $this->patient, $this->medecin->praticien, 'Bilan', TypeDocument::Resultat,
        UploadedFile::fake()->createWithContent('bilan.pdf', $this->pdf),
    ))->toThrow(RuntimeException::class);

    expect(Document::count())->toBe(0)
        ->and(AuditLog::where('action', 'document.uploaded')->count())->toBe(0);
});

it('reports a rotation failure and keeps the old file readable when the new one cannot be written', function () {
    $document = ($this->creer)();
    $avant = Storage::disk('local')->get($document->chemin);
    config([
        'medlink.dossier.cles_precedentes' => [config('medlink.dossier.cle_fichiers')],
        'medlink.dossier.cle_fichiers' => 'base64:'.base64_encode(Encrypter::generateKey('aes-256-gcm')),
    ]);
    ($this->verrouiller)();

    $this->artisan('documents:rechiffrer')
        ->expectsOutput('0 document(s) rechiffré(s).')
        ->expectsOutputToContain((string) $document->id)
        ->assertExitCode(1);

    expect(Storage::disk('local')->get($document->chemin))->toBe($avant)
        ->and(app(CoffreDocuments::class)->lire($document))->toBe($this->pdf);
});

it('answers 404, never 500, to a forged record or document id in the address', function (string $role, string $adresse) {
    config(['app.debug' => false]);
    $compte = $role === 'praticien' ? $this->medecin : $this->compte;

    $this->actingAs($compte)->get($adresse)->assertNotFound();
})->with([
    ['praticien', '/praticien/patients/abc'],
    ['praticien', '/praticien/patients/99999999999999999999'],
    ['praticien', '/praticien/comptes-rendus/abc'],
    ['praticien', '/praticien/documents/abc/telecharger'],
    ['patient', '/patient/documents/abc/telecharger'],
    ['patient', '/patient/documents/12abc/telecharger'],
    ['patient', '/patient/documents/99999999999999999999/telecharger'],
]);

it('logs a patient attempt to download a document that is not theirs', function () {
    $autre = Document::factory()->publie()->create();

    $this->actingAs($this->compte)->get(route('patient.documents.download', $autre))->assertNotFound();

    $trace = AuditLog::where('action', 'document.downloaded')->sole();
    expect($trace->result->value)->toBe('denied')
        ->and($trace->user_id)->toBe($this->compte->id)
        ->and($trace->context)->toMatchArray(['document_id' => $autre->id, 'patient_id' => $this->patient->id, 'role' => 'patient']);
});

it('ignores spaces around the previous file keys', function () {
    $document = ($this->creer)();
    config([
        'medlink.dossier.cles_precedentes' => [' '.config('medlink.dossier.cle_fichiers').' '],
        'medlink.dossier.cle_fichiers' => 'base64:'.base64_encode(Encrypter::generateKey('aes-256-gcm')),
    ]);

    expect(app(CoffreDocuments::class)->lire($document))->toBe($this->pdf);
});

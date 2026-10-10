<?php

use App\Dossier\Antivirus;
use App\Dossier\CoffreDocuments;
use App\Dossier\DepotDocument;
use App\Enums\FormatDocument;
use App\Enums\TypeDocument;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Patient;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\FauxAntivirus;

/** PRA-06, R4, R5 : taille, vrai format, antivirus, puis seulement coffre et base. */
beforeEach(function () {
    Storage::fake('local');
    $this->seed(RoleSeeder::class);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->actingAs($this->medecin);
    $this->patient = Patient::factory()->create();
    $this->pdf = "%PDF-1.4\nrésultats du bilan";
    $this->messageFormat = 'Formats acceptés : PDF, JPEG ou PNG, 10 Mo au plus.';
    $this->antivirus = FauxAntivirus::sain();
    app()->instance(Antivirus::class, $this->antivirus);
    $this->deposer = fn (string $nom, string $contenu) => app(DepotDocument::class)->deposer(
        $this->patient, $this->medecin->praticien, 'Bilan lipidique', TypeDocument::Resultat,
        UploadedFile::fake()->createWithContent($nom, $contenu),
    );
    $this->erreur = function (string $nom, string $contenu): string {
        try {
            ($this->deposer)($nom, $contenu);
        } catch (ValidationException $e) {
            return $e->errors()['fichier'][0];
        }
        throw new RuntimeException('dépôt accepté à tort');
    };
});

it('stores a valid PDF as an unpublished document', function () {
    $document = ($this->deposer)('bilan.pdf', $this->pdf);

    expect($document->publie_le)->toBeNull()
        ->and($document->format)->toBe(FormatDocument::Pdf)
        ->and($document->type)->toBe(TypeDocument::Resultat)
        ->and($document->taille)->toBe(strlen($this->pdf))
        ->and($document->empreinte)->toBe(hash('sha256', $this->pdf))
        ->and($document->patient_id)->toBe($this->patient->id)
        ->and($document->praticien_id)->toBe($this->medecin->praticien->id)
        ->and(app(CoffreDocuments::class)->lire($document->fresh()))->toBe($this->pdf)
        ->and($this->antivirus->analyses())->toBe([$this->pdf]);

    $trace = AuditLog::where('action', 'document.uploaded')->sole();
    expect((int) $trace->subject_id)->toBe($document->id)
        ->and(json_encode($trace->context))->not->toContain('Bilan lipidique');
});

it('refuses a file that is not really a PDF, JPEG or PNG', function (string $nom, string $contenu) {
    expect(($this->erreur)($nom, $contenu))->toBe($this->messageFormat)
        ->and(Storage::disk('local')->allFiles('documents'))->toBeEmpty()
        ->and(Document::count())->toBe(0)
        ->and(AuditLog::where('action', 'document.rejected')->sole()->context['motif_refus'])->toBe('format')
        ->and($this->antivirus->analyses())->toBeEmpty();
})->with([
    'exécutable nommé .pdf' => ['ordonnance.pdf', "MZ\x90\x00programme"],
    'texte nommé .png' => ['radio.png', 'pas une image'],
]);

it('refuses an empty file or one over 10 MB', function (int $taille, string $motif) {
    $contenu = $taille === 0 ? '' : "%PDF-1.4\n".str_repeat('a', $taille - 9);

    expect(($this->erreur)('bilan.pdf', $contenu))->toBe($this->messageFormat)
        ->and(Storage::disk('local')->allFiles('documents'))->toBeEmpty()
        ->and(AuditLog::where('action', 'document.rejected')->sole()->context['motif_refus'])->toBe($motif)
        ->and($this->antivirus->analyses())->toBeEmpty();
})->with(['vide' => [0, 'vide'], '10 Mo + 1 octet' => [10240 * 1024 + 1, 'taille']]);

it('accepts a file of exactly 10 MB', function () {
    $document = ($this->deposer)('bilan.pdf', "%PDF-1.4\n".str_repeat('a', 10240 * 1024 - 9));

    expect($document->taille)->toBe(10240 * 1024);
});

it('blocks an infected file and logs the detection', function () {
    app()->instance(Antivirus::class, FauxAntivirus::infecte('Eicar-Test-Signature'));

    expect(($this->erreur)('bilan.pdf', $this->pdf))->toBe('Ce fichier a été bloqué par l’analyse antivirus.')
        ->and(Storage::disk('local')->allFiles('documents'))->toBeEmpty()
        ->and(Document::count())->toBe(0)
        ->and(AuditLog::where('action', 'document.virus_detected')->sole()->context['signature'])->toBe('Eicar-Test-Signature');
});

it('refuses to store anything while the antivirus is unavailable', function () {
    app()->instance(Antivirus::class, FauxAntivirus::indisponible());

    expect(($this->erreur)('bilan.pdf', $this->pdf))->toBe('L’analyse antivirus est indisponible, réessayez dans quelques minutes.')
        ->and(Storage::disk('local')->allFiles('documents'))->toBeEmpty()
        ->and(Document::count())->toBe(0)
        ->and(AuditLog::where('action', 'document.rejected')->sole()->context['motif_refus'])->toBe('antivirus_indisponible');
});

<?php

use App\Dossier\Antivirus;
use App\Dossier\CoffreDocuments;
use App\Enums\FormatDocument;
use App\Models\CompteRendu;
use App\Models\Document;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DossierDemoSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FauxAntivirus;

beforeEach(fn () => Storage::fake('local'));

it('gives the demo patient a two-version report, a published PDF and an unpublished image', function () {
    $this->seed(DatabaseSeeder::class);

    $patient = User::where('email', 'patient@demo.medlink.tn')->sole()->patient;
    $compteRendu = CompteRendu::where('patient_id', $patient->id)->sole();
    $documents = Document::where('patient_id', $patient->id)->orderBy('id')->get();

    expect($compteRendu->versions)->toHaveCount(2)
        ->and($compteRendu->praticien->user->email)->toBe('dr.benali@demo.medlink.tn')
        ->and($documents)->toHaveCount(2)
        ->and($documents[0]->format)->toBe(FormatDocument::Pdf)
        ->and($documents[0]->estPublie())->toBeTrue()
        ->and($documents[1]->format)->toBe(FormatDocument::Png)
        ->and($documents[1]->publie_le)->toBeNull();

    foreach ($documents as $document) {
        expect(app(CoffreDocuments::class)->lire($document))->not->toBeEmpty();
    }

    $this->seed(DossierDemoSeeder::class);
    expect(CompteRendu::where('patient_id', $patient->id)->count())->toBe(1)
        ->and(Document::where('patient_id', $patient->id)->count())->toBe(2);
});

it('stores no demo file when the antivirus is unavailable', function () {
    app()->instance(Antivirus::class, FauxAntivirus::indisponible());

    $this->seed(DatabaseSeeder::class);

    expect(Document::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and(CompteRendu::count())->toBe(1);
});

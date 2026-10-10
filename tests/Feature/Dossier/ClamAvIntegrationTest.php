<?php

use App\Dossier\Antivirus;
use App\Dossier\ClamAvAntivirus;
use App\Dossier\DepotDocument;
use App\Enums\TypeDocument;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Patient;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Le vrai service clamd (docker compose up -d clamav) : lancé à part avec
 * php artisan test --group=clamav, exclu de composer test pour ne pas dépendre du conteneur.
 * Le client est construit ici : les autres tests utilisent le faux antivirus (Tests\TestCase).
 */
function vraiClamAv(): ClamAvAntivirus
{
    return new ClamAvAntivirus(
        (string) config('medlink.dossier.clamav.hote'),
        (int) config('medlink.dossier.clamav.port'),
        (int) config('medlink.dossier.clamav.delai_secondes'),
    );
}

it('detects the EICAR test file with the real clamd', function () {
    $eicar = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    expect(vraiClamAv()->analyser($eicar))->toContain('Eicar');
})->group('clamav');

it('lets a harmless file through the real clamd', function () {
    expect(vraiClamAv()->analyser('%PDF-1.4 compte rendu anodin'))->toBeNull();
})->group('clamav');

it('blocks a real PDF carrying the EICAR test file through the whole deposit', function () {
    $this->seed(RoleSeeder::class);
    $medecin = praticienWithFiche(['Tunis']);
    $this->actingAs($medecin);
    app()->instance(Antivirus::class, vraiClamAv());
    $eicar = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
    // Le vrai format est vérifié avant l'antivirus : le fichier de test doit donc être un PDF valide.
    $pdf = "%PDF-1.4\n1 0 obj\n<< /Length ".strlen($eicar)." >>\nstream\n{$eicar}\nendstream\nendobj\n%%EOF\n";

    expect(fn () => app(DepotDocument::class)->deposer(
        Patient::factory()->create(), $medecin->praticien, 'Bilan', TypeDocument::Resultat,
        UploadedFile::fake()->createWithContent('bilan.pdf', $pdf),
    ))->toThrow(ValidationException::class, DepotDocument::MESSAGE_VIRUS);

    expect(Document::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty()
        ->and(AuditLog::where('action', 'document.virus_detected')->sole()->context['signature'])->toContain('Eicar');
})->group('clamav');

it('answers the supervision ping with the real clamd', function () {
    expect(vraiClamAv()->disponible())->toBeTrue();
})->group('clamav');

<?php

use App\Dossier\CoffreDocuments;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Patient;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/** PAT-08, RG-06, RG-07 : le patient ne voit que ses documents publiés et non retirés. */
beforeEach(function () {
    Storage::fake('local');
    $this->seed(RoleSeeder::class);
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->pdf = "%PDF-1.4\nnumération formule sanguine";
    $this->document = function (array $attributs = []): Document {
        return Document::factory()->publie()->create([
            'patient_id' => $this->patient->id,
            'praticien_id' => $this->medecin->praticien->id,
            'chemin' => app(CoffreDocuments::class)->ecrire($this->pdf),
            'empreinte' => hash('sha256', $this->pdf),
            'taille' => strlen($this->pdf),
            ...$attributs,
        ]);
    };
});

it('lists only published documents of the patient, newest first, and logs the listing', function () {
    $ancien = ($this->document)(['titre' => 'Radio thorax', 'publie_le' => now()->subDays(10)]);
    $recent = ($this->document)(['titre' => 'Bilan sanguin', 'publie_le' => now()->subDay()]);
    ($this->document)(['publie_le' => null]);
    Document::factory()->retire()->create(['patient_id' => $this->patient->id]);
    Document::factory()->publie()->create();

    $this->actingAs($this->compte)->get(route('patient.documents.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient/documents/index')
            ->has('documents', 2)
            ->where('documents.0.id', $recent->id)
            ->where('documents.0.titre', 'Bilan sanguin')
            ->where('documents.0.praticien', $this->medecin->name)
            ->where('documents.1.id', $ancien->id));

    $trace = AuditLog::where('action', 'documents.listed')->sole();
    expect($trace->context)->toMatchArray(['patient_id' => $this->patient->id])
        ->and(json_encode($trace->context))->not->toContain('Bilan');
});

it('shows an empty list to a patient account without a record', function () {
    $sansDossier = userWithRole(Role::Patient);

    $this->actingAs($sansDossier)->get(route('patient.documents.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('documents', 0));
});

it('downloads an own published document and logs it', function () {
    $document = ($this->document)();

    $reponse = $this->actingAs($this->compte)->get(route('patient.documents.download', $document));

    $reponse->assertOk()
        ->assertHeader('Content-Disposition', "attachment; filename=\"medlink-document-{$document->id}.pdf\"")
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($reponse->getContent())->toBe($this->pdf)
        ->and(AuditLog::where('action', 'document.downloaded')->sole()->context)
        ->toMatchArray(['document_id' => $document->id, 'patient_id' => $this->patient->id, 'role' => 'patient']);
});

it('returns 404 for another patient\'s, an unpublished or a withdrawn document', function (string $cas) {
    $document = match ($cas) {
        'autre patient' => Document::factory()->publie()->create(),
        'non publié' => ($this->document)(['publie_le' => null]),
        'retiré' => ($this->document)(['retire_le' => now(), 'retire_par_user_id' => $this->medecin->id]),
    };

    $this->actingAs($this->compte)->get(route('patient.documents.download', $document))->assertNotFound();

    // Aucun téléchargement réussi ; la tentative est tracée comme refusée.
    expect(AuditLog::where('action', 'document.downloaded')->where('result', 'success')->count())->toBe(0)
        ->and(AuditLog::where('action', 'document.downloaded')->where('result', 'denied')->count())->toBe(1);
})->with(['autre patient', 'non publié', 'retiré']);

it('refuses patients\' routes to staff', function (Role $role) {
    $document = ($this->document)();
    $personnel = userWithRole($role);

    $this->actingAs($personnel)->get(route('patient.documents.index'))->assertForbidden();
    $this->actingAs($personnel)->get(route('patient.documents.download', $document))->assertForbidden();
})->with([Role::Praticien, Role::Administratif, Role::Dsi]);

it('counts on the dashboard the published documents not downloaded yet', function () {
    $lu = ($this->document)();
    ($this->document)();
    ($this->document)(['publie_le' => null]);
    $this->actingAs($this->compte)->get(route('patient.documents.download', $lu));

    $this->actingAs($this->compte)->get(route('patient.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('nouveauxDocuments', 1));
});

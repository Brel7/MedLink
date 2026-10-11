<?php

use App\Dossier\Antivirus;
use App\Enums\Role;
use App\Enums\TypeDocument;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Patient;
use App\Models\RendezVous;
use App\Notifications\Dossier\DocumentDisponible;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FauxAntivirus;

/** PRA-06, R6 : le praticien dépose, publie, retire et télécharge ; le patient est prévenu sans titre. */
beforeEach(function () {
    Storage::fake('local');
    app()->instance(Antivirus::class, FauxAntivirus::sain());
    $this->seed(RoleSeeder::class);
    $this->medecin = praticienWithFiche(['Tunis']);
    $this->confrere = praticienWithFiche(['Tunis'], 'Cardiologie');
    $this->compte = userWithRole(Role::Patient);
    $this->patient = Patient::factory()->create(['user_id' => $this->compte->id]);
    RendezVous::factory()->create(['patient_id' => $this->patient->id, 'praticien_id' => $this->medecin->praticien->id]);
    RendezVous::factory()->create([
        'patient_id' => $this->patient->id, 'praticien_id' => $this->confrere->praticien->id,
        'debut' => now()->addWeeks(2), 'fin' => now()->addWeeks(2)->addMinutes(20),
    ]);
    $this->pdf = "%PDF-1.4\nbilan lipidique : LDL 1,2 g/L";
    $this->deposer = fn (array $champs = []) => $this->actingAs($this->medecin)->post(
        route('praticien.documents.store', $this->patient),
        ['titre' => 'Bilan lipidique', 'type' => 'resultat', 'fichier' => UploadedFile::fake()->createWithContent('bilan.pdf', $this->pdf), ...$champs],
    );
    $this->document = function (): Document {
        ($this->deposer)()->assertSessionHasNoErrors();

        return Document::sole();
    };
});

it('uploads a document that stays hidden until published', function () {
    ($this->deposer)()->assertSessionHasNoErrors()->assertRedirect(route('praticien.patients.show', $this->patient));

    $document = Document::sole();
    expect($document->titre)->toBe('Bilan lipidique')
        ->and($document->type)->toBe(TypeDocument::Resultat)
        ->and($document->publie_le)->toBeNull()
        ->and(Document::query()->publies()->count())->toBe(0)
        ->and(AuditLog::where('action', 'document.uploaded')->count())->toBe(1);
});

it('publishes once, notifies the patient without the title', function () {
    Notification::fake();
    $document = ($this->document)();

    $this->actingAs($this->medecin)->post(route('praticien.documents.publish', $document))->assertRedirect();

    expect($document->fresh()->estPublie())->toBeTrue()
        ->and(AuditLog::where('action', 'document.published')->sole()->context['document_id'])->toBe($document->id);
    Notification::assertSentTo($this->compte, DocumentDisponible::class, function (DocumentDisponible $notification) {
        $mail = $notification->toMail($this->compte);
        $texte = json_encode([$mail->subject, $mail->introLines, $mail->outroLines, $mail->actionText, $notification->toArray($this->compte)]);

        expect($notification->via($this->compte))->toBe(['mail', 'database'])
            ->and($mail->subject)->toBe('Un nouveau document est disponible')
            ->and($mail->introLines)->toContain('Un nouveau document est disponible dans votre espace MedLink.')
            ->and($mail->outroLines)->toContain('Ce message ne contient aucune donnée médicale.')
            ->and($mail->actionText)->toBe('Voir mes résultats')
            ->and($notification->toArray($this->compte)['type'])->toBe('dossier.document')
            ->and($texte)->not->toContain('Bilan')->not->toContain('lipidique')->not->toContain('resultat')->not->toContain('Résultat');

        return true;
    });

    $this->actingAs($this->medecin)->post(route('praticien.documents.publish', $document))->assertForbidden();
});

it('withdraws a published document without deleting it', function () {
    $document = ($this->document)();
    $this->actingAs($this->medecin)->post(route('praticien.documents.publish', $document));

    $this->actingAs($this->medecin)->post(route('praticien.documents.withdraw', $document))->assertRedirect();

    $document->refresh();
    expect($document->retire_le)->not->toBeNull()
        ->and($document->retire_par_user_id)->toBe($this->medecin->id)
        ->and($document->estPublie())->toBeFalse()
        ->and(Storage::disk('local')->exists($document->chemin))->toBeTrue()
        ->and(AuditLog::where('action', 'document.withdrawn')->count())->toBe(1);

    $this->actingAs($this->medecin)->post(route('praticien.documents.withdraw', $document))->assertForbidden();
});

it('cannot withdraw a document that was never published', function () {
    $document = ($this->document)();

    $this->actingAs($this->medecin)->post(route('praticien.documents.withdraw', $document))->assertForbidden();
});

it('lets only the author publish', function () {
    $document = ($this->document)();

    $this->actingAs($this->confrere)->post(route('praticien.documents.publish', $document))->assertForbidden();

    expect($document->fresh()->publie_le)->toBeNull();
});

// SP5 R16 : un document publié par erreur doit pouvoir être retiré même en l'absence de son auteur.
it('lets a colleague in relation withdraw a published document, logged with who did it', function () {
    $document = ($this->document)();
    $this->actingAs($this->medecin)->post(route('praticien.documents.publish', $document));

    $this->actingAs($this->confrere)->post(route('praticien.documents.withdraw', $document))->assertRedirect();

    $document->refresh();
    $journal = AuditLog::where('action', 'document.withdrawn')->sole();
    expect($document->retire_le)->not->toBeNull()
        ->and($document->retire_par_user_id)->toBe($this->confrere->id)
        ->and($journal->user_id)->toBe($this->confrere->id)
        ->and($journal->context)->toMatchArray(['document_id' => $document->id, 'praticien_id' => $this->medecin->praticien->id, 'retire_par_auteur' => false]);
});

it('still refuses to withdraw for a practitioner without relation', function () {
    $document = ($this->document)();
    $this->actingAs($this->medecin)->post(route('praticien.documents.publish', $document));
    $etranger = praticienWithFiche(['Tunis'], 'Dermatologie');

    $this->actingAs($etranger)->post(route('praticien.documents.withdraw', $document))->assertForbidden();

    expect($document->fresh()->retire_le)->toBeNull();
});

it('offers the withdraw action to every practitioner in relation, publishing to the author only', function () {
    $document = ($this->document)();
    $this->actingAs($this->medecin)->post(route('praticien.documents.publish', $document));

    $this->actingAs($this->confrere)->get(route('praticien.patients.show', $this->patient))
        ->assertInertia(fn (Assert $page) => $page
            ->where('documents.0.actions', false)
            ->where('documents.0.retirable', true));
});

it('lets a colleague in relation download, but not a practitioner without relation', function () {
    $document = ($this->document)();
    $etranger = praticienWithFiche(['Tunis'], 'Dermatologie');

    $this->actingAs($this->confrere)->get(route('praticien.documents.download', $document))->assertOk();
    $this->actingAs($etranger)->get(route('praticien.documents.download', $document))->assertForbidden();
    $this->actingAs($etranger)->post(route('praticien.documents.store', $this->patient), [
        'titre' => 'Intrus', 'type' => 'document', 'fichier' => UploadedFile::fake()->createWithContent('a.pdf', $this->pdf),
    ])->assertForbidden();

    expect(Document::count())->toBe(1);
});

it('downloads with neutral headers and logs it', function () {
    $document = ($this->document)();

    $reponse = $this->actingAs($this->medecin)->get(route('praticien.documents.download', $document));

    $reponse->assertOk()
        ->assertHeader('Content-Disposition', "attachment; filename=\"medlink-document-{$document->id}.pdf\"")
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($reponse->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($reponse->getContent())->toBe($this->pdf)
        ->and(AuditLog::where('action', 'document.downloaded')->sole()->context)
        ->toMatchArray(['document_id' => $document->id, 'patient_id' => $this->patient->id, 'role' => 'praticien']);
});

it('stores a hostile file name under a random path', function (string $nom) {
    ($this->deposer)(['fichier' => UploadedFile::fake()->createWithContent($nom, $this->pdf)])->assertSessionHasNoErrors();

    $document = Document::sole();
    expect($document->chemin)->toMatch('#^documents/[0-9a-f-]{36}\.bin$#')
        ->and(Storage::disk('local')->allFiles())->toBe([$document->chemin]);
    $this->actingAs($this->medecin)->get(route('praticien.documents.download', $document))
        ->assertHeader('Content-Disposition', "attachment; filename=\"medlink-document-{$document->id}.pdf\"");
})->with([
    'remontée de dossier' => ['../../.env.pdf'],
    'nom de 300 caractères avec contrôles' => [str_repeat("a\x01\x1F\"", 75).'.pdf'],
]);

it('rejects forged fields', function (array $champs, string $cle) {
    ($this->deposer)($champs)->assertSessionHasErrors($cle);

    expect(Document::count())->toBe(0);
})->with([
    'titre tableau' => [['titre' => ['a', 'b']], 'titre'],
    'titre vide' => [['titre' => ''], 'titre'],
    'titre de 151 caractères' => [['titre' => str_repeat('a', 151)], 'titre'],
    'type inconnu' => [['type' => 'ordonnance'], 'type'],
    'type tableau' => [['type' => ['resultat']], 'type'],
    'fichier absent' => [['fichier' => null], 'fichier'],
    'fichier texte' => [['fichier' => 'pas un fichier'], 'fichier'],
]);

it('refuses a tampered file with the neutral error page', function () {
    config(['app.debug' => false]);
    $document = ($this->document)();
    Storage::disk('local')->put($document->chemin, 'contenu remplacé');

    $reponse = $this->actingAs($this->medecin)->get(route('praticien.documents.download', $document));

    $reponse->assertStatus(500);
    expect($reponse->getContent())->not->toContain('DocumentAltere')->not->toContain('indéchiffrable')->not->toContain($document->chemin)
        ->and(AuditLog::where('action', 'document.integrity_failed')->sole()->context['document_id'])->toBe($document->id)
        ->and(AuditLog::where('action', 'document.downloaded')->count())->toBe(0);
});

it('does not notify a patient without an active account', function (string $cas) {
    Notification::fake();
    if ($cas === 'sans compte') {
        $this->patient->update(['user_id' => null]);
    } else {
        $this->compte->forceFill(['status' => UserStatus::Disabled])->save();
    }
    $document = ($this->document)();

    $this->actingAs($this->medecin)->post(route('praticien.documents.publish', $document))->assertRedirect();

    expect($document->fresh()->estPublie())->toBeTrue();
    Notification::assertNothingSent();
})->with(['sans compte', 'compte désactivé']);

it('drops a queued notification when the document was withdrawn meanwhile', function () {
    $document = ($this->document)();
    $document->forceFill(['publie_le' => now(), 'retire_le' => now(), 'retire_par_user_id' => $this->medecin->id])->save();

    expect((new DocumentDisponible($document))->shouldSend($this->compte, 'mail'))->toBeFalse();
});

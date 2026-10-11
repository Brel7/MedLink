<?php

use App\Enums\Role;
use App\Models\ActivationCode;
use App\Models\AuditLog;
use App\Models\Patient;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/** ADM-04, RG-09, spec SP5 R6 : dossiers patients et codes d'activation par le personnel administratif. */
beforeEach(function () {
    // La séquence des numéros n'est pas annulée par le rollback des tests : on la remet au départ.
    DB::statement("select setval('patients_record_seq', 101, false)");
    $this->seed(RoleSeeder::class);
    $this->admin = userWithRole(Role::Administratif);
    $this->saisie = [
        'nom' => 'Ben Ali', 'prenom' => 'Meriem', 'date_naissance' => '1990-04-12',
        'telephone' => '+216 22 333 444', 'identite_controlee' => '1',
    ];
});

it('creates a record with a sequential number after identity check', function () {
    Patient::factory()->create(['record_number' => 'ML-000300']);

    $reponse = $this->actingAs($this->admin)->post(route('administratif.dossiers.store'), $this->saisie);

    $patient = Patient::where('record_number', 'ML-000301')->sole();
    $reponse->assertRedirect(route('administratif.dossiers.show', $patient));
    expect($patient->last_name)->toBe('Ben Ali')
        ->and($patient->first_name)->toBe('Meriem')
        ->and($patient->birth_date)->toBe('1990-04-12')
        ->and($patient->identite_controlee_par_user_id)->toBe($this->admin->id)
        ->and($patient->identite_controlee_le)->not->toBeNull()
        ->and(DB::table('patients')->where('id', $patient->id)->value('last_name'))->not->toContain('Ben Ali');

    $traces = AuditLog::whereIn('action', ['patient.created', 'patient.identity_verified'])->get();
    expect($traces->pluck('action')->sort()->values()->all())->toBe(['patient.created', 'patient.identity_verified'])
        ->and($traces->pluck('context')->toJson())->not->toContain('Ben Ali')->not->toContain('Meriem')->not->toContain('1990');
});

it('refuses an invalid record', function (array $modification, string $champ) {
    $this->actingAs($this->admin)->post(route('administratif.dossiers.store'), [...$this->saisie, ...$modification])
        ->assertSessionHasErrors($champ);

    expect(Patient::count())->toBe(0);
})->with([
    'identité non contrôlée' => [['identite_controlee' => null], 'identite_controlee'],
    'naissance future' => [['date_naissance' => now()->addDay()->toDateString()], 'date_naissance'],
    'naissance inexistante' => [['date_naissance' => '2001-02-30'], 'date_naissance'],
    'nom en tableau' => [['nom' => ['x']], 'nom'],
    'prénom vide' => [['prenom' => ''], 'prenom'],
    'téléphone invalide' => [['telephone' => 'appelez-moi'], 'telephone'],
]);

it('checks the identity of an existing record, once', function () {
    $patient = Patient::factory()->nonControle()->create();

    $this->actingAs($this->admin)->post(route('administratif.dossiers.verify-identity', $patient), ['identite_controlee' => '1'])
        ->assertRedirect();
    $premiere = $patient->refresh()->identite_controlee_le;

    $this->travel(1)->hours();
    $this->actingAs($this->admin)->post(route('administratif.dossiers.verify-identity', $patient), ['identite_controlee' => '1']);

    expect($premiere)->not->toBeNull()
        ->and($patient->refresh()->identite_controlee_le->equalTo($premiere))->toBeTrue()
        ->and($patient->identite_controlee_par_user_id)->toBe($this->admin->id)
        ->and(AuditLog::where('action', 'patient.identity_verified')->count())->toBe(1);
});

it('issues an activation code shown once, cancelling the previous one', function () {
    $patient = Patient::factory()->create();

    $this->actingAs($this->admin)->post(route('administratif.dossiers.issue-code', $patient))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('administratif/dossiers/show')->has('code'));
    $this->actingAs($this->admin)->post(route('administratif.dossiers.issue-code', $patient))->assertOk();

    expect(ActivationCode::where('patient_id', $patient->id)->count())->toBe(2)
        ->and(ActivationCode::where('patient_id', $patient->id)->whereNull('used_at')->count())->toBe(1)
        ->and(AuditLog::where('action', 'activation.code_issued')->count())->toBe(2);

    $this->actingAs($this->admin)->get(route('administratif.dossiers.show', $patient))
        ->assertInertia(fn (Assert $page) => $page->missing('code'));
});

// Spec SP5 R6 : la page du code est chiffrée dans l'historique du navigateur ; la liste (lien « Retour aux dossiers »)
// et la fiche (où ramène le rechargement de la page du code) effacent la clé, si bien que « Précédent » redemande au serveur.
it('keeps the activation code out of the browser history', function () {
    $patient = Patient::factory()->create();

    expect($this->actingAs($this->admin)->post(route('administratif.dossiers.issue-code', $patient))->inertiaPage())
        ->toHaveKey('encryptHistory', true)
        ->and($this->actingAs($this->admin)->get(route('administratif.dossiers.index'))->inertiaPage())
        ->toHaveKey('clearHistory', true)
        ->and($this->actingAs($this->admin)->get(route('administratif.dossiers.show', $patient))->inertiaPage())
        ->toHaveKey('clearHistory', true);
});

it('refuses a code when identity was never checked', function () {
    $patient = Patient::factory()->nonControle()->create();

    $this->actingAs($this->admin)->post(route('administratif.dossiers.issue-code', $patient))->assertSessionHasErrors('identite');

    expect(ActivationCode::count())->toBe(0);

    $this->artisan('medlink:activation-code', ['record_number' => $patient->record_number])
        ->expectsOutputToContain('identité')
        ->assertFailed();
});

it('refuses a code for an already linked record', function () {
    $patient = Patient::factory()->create(['user_id' => userWithRole(Role::Patient)->id]);

    $this->actingAs($this->admin)->post(route('administratif.dossiers.issue-code', $patient))->assertSessionHasErrors('dossier');

    expect(ActivationCode::count())->toBe(0);
});

it('finds a record by its number only', function () {
    $patient = Patient::factory()->create(['record_number' => 'ML-000300']);

    $this->actingAs($this->admin)->get(route('administratif.dossiers.index', ['numero' => ' ml-000300 ']))
        ->assertRedirect(route('administratif.dossiers.show', $patient));

    $this->actingAs($this->admin)->get(route('administratif.dossiers.index', ['numero' => 'ML-999999']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('introuvable', true));
});

it('logs every opening of a record', function () {
    $patient = Patient::factory()->create();

    $this->actingAs($this->admin)->get(route('administratif.dossiers.show', $patient))->assertOk();

    expect(AuditLog::where('action', 'patient.viewed')->sole()->context)->toMatchArray(['patient_id' => $patient->id]);
});

it('answers 404 to an unknown or forged record id', function (string $adresse) {
    $this->actingAs($this->admin)->get($adresse)->assertNotFound();
})->with(['/administratif/dossiers/999999', '/administratif/dossiers/abc', '/administratif/dossiers/1%20OR%201=1']);

it('forbids the screens to every other role', function (Role $role) {
    $patient = Patient::factory()->create();
    $autre = userWithRole($role);

    $this->actingAs($autre)->get(route('administratif.dossiers.index'))->assertForbidden();
    $this->actingAs($autre)->get(route('administratif.dossiers.show', $patient))->assertForbidden();
    $this->actingAs($autre)->post(route('administratif.dossiers.store'), $this->saisie)->assertForbidden();
    $this->actingAs($autre)->post(route('administratif.dossiers.issue-code', $patient))->assertForbidden();
})->with([Role::Praticien, Role::Patient, Role::Dsi]);

// Démonstration du lot A : recharger la page du code (adresse de l'action POST) donnait une erreur 405.
it('sends a reload of the code page back to the record, without the code', function () {
    $patient = Patient::factory()->create();

    $this->actingAs($this->admin)->get("/administratif/dossiers/{$patient->id}/code")
        ->assertRedirect(route('administratif.dossiers.show', $patient));

    expect(ActivationCode::count())->toBe(0);
});

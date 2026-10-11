<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

/** ADM-02, spec SP5 R1 à R5 : cycle de vie des comptes par le personnel administratif. */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->admin = userWithRole(Role::Administratif);
});

function ouvrirSessionDe(User $user): void
{
    DB::table('sessions')->insert([
        'id' => 'session-'.$user->id.'-'.uniqid(), 'user_id' => $user->id, 'ip_address' => '10.0.0.1',
        'user_agent' => 'Pest', 'payload' => '', 'last_activity' => now()->getTimestamp(),
    ]);
}

function sessionsOuvertes(User $user): int
{
    return DB::table('sessions')->where('user_id', $user->id)->count();
}

it('creates a staff account without role and shows the temporary password once', function () {
    $reponse = $this->actingAs($this->admin)->post(route('administratif.comptes.store'), [
        'name' => 'Leila Ben Salah',
        'email' => 'Leila.BenSalah@Clinique.tn',
    ]);

    $compte = User::where('email', 'leila.bensalah@clinique.tn')->sole();
    $motDePasse = null;
    $reponse->assertOk()->assertInertia(function (Assert $page) use (&$motDePasse) {
        $page->component('administratif/comptes/mot-de-passe')->has('motDePasse');
        $motDePasse = $page->toArray()['props']['motDePasse'];
    });

    expect($compte->getRoleNames())->toBeEmpty()
        ->and($compte->must_change_password)->toBeTrue()
        ->and($compte->email_verified_at)->not->toBeNull()
        ->and(Hash::check($motDePasse, $compte->password))->toBeTrue()
        ->and(AuditLog::where('action', 'account.created')->sole()->context)->toMatchArray(['user_id' => $compte->id]);

    // Le clair n'est nulle part ailleurs : ni dans le journal, ni dans la page suivante.
    expect(AuditLog::all()->pluck('context')->toJson())->not->toContain($motDePasse);
    $this->actingAs($this->admin)->get(route('administratif.comptes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('administratif/comptes/index')->missing('motDePasse'));
});

it('refuses a duplicate email whatever its case', function () {
    User::factory()->create(['email' => 'leila@clinique.tn']);

    $this->actingAs($this->admin)->post(route('administratif.comptes.store'), ['name' => 'Leila', 'email' => 'LEILA@clinique.tn'])
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(2);
});

it('refuses array, empty or overlong fields', function (array $saisie, string $champ) {
    $this->actingAs($this->admin)->post(route('administratif.comptes.store'), $saisie)->assertSessionHasErrors($champ);
})->with([
    'nom en tableau' => [['name' => ['x'], 'email' => 'a@clinique.tn'], 'name'],
    'nom vide' => [['name' => '', 'email' => 'a@clinique.tn'], 'name'],
    'nom trop long' => [['name' => str_repeat('a', 256), 'email' => 'a@clinique.tn'], 'name'],
    'email invalide' => [['name' => 'Leila', 'email' => 'pas-un-email'], 'email'],
    'email en tableau' => [['name' => 'Leila', 'email' => ['a@clinique.tn']], 'email'],
]);

it('forces the password change then lands on the pending page', function () {
    $this->actingAs($this->admin)->post(route('administratif.comptes.store'), ['name' => 'Karim', 'email' => 'karim@clinique.tn']);
    $compte = User::where('email', 'karim@clinique.tn')->sole();

    $this->actingAs($compte)->get('/dashboard')->assertRedirect(route('security.password.forced'));

    $compte->forceFill(['must_change_password' => false])->save();
    $this->actingAs($compte->refresh())->get('/dashboard')->assertRedirect(route('compte.en-attente'));
});

it('deactivates an account and kills its sessions', function () {
    $cible = userWithRole(Role::Praticien);
    ouvrirSessionDe($cible);

    $this->actingAs($this->admin)->post(route('administratif.comptes.deactivate', $cible))->assertRedirect();

    expect($cible->refresh()->status)->toBe(UserStatus::Disabled)
        ->and(sessionsOuvertes($cible))->toBe(0)
        ->and(AuditLog::where('action', 'account.deactivated')->where('subject_id', (string) $cible->id)->exists())->toBeTrue();
});

it('reactivates a deactivated account', function () {
    $cible = userWithRole(Role::Praticien, ['status' => UserStatus::Disabled]);

    $this->actingAs($this->admin)->post(route('administratif.comptes.reactivate', $cible))->assertRedirect();

    expect($cible->refresh()->status)->toBe(UserStatus::Active)
        ->and(AuditLog::where('action', 'account.reactivated')->exists())->toBeTrue();
});

it('refuses to deactivate oneself', function () {
    $this->actingAs($this->admin)->post(route('administratif.comptes.deactivate', $this->admin))->assertForbidden();

    expect($this->admin->refresh()->status)->toBe(UserStatus::Active);
});

it('refuses to deactivate the last active DSI', function () {
    $dsi = userWithRole(Role::Dsi);
    userWithRole(Role::Dsi, ['status' => UserStatus::Disabled]);

    $this->actingAs($this->admin)->post(route('administratif.comptes.deactivate', $dsi))->assertForbidden();

    expect($dsi->refresh()->status)->toBe(UserStatus::Active);
});

it('deactivates a DSI when another one stays active', function () {
    $dsi = userWithRole(Role::Dsi);
    userWithRole(Role::Dsi);

    $this->actingAs($this->admin)->post(route('administratif.comptes.deactivate', $dsi))->assertRedirect();

    expect($dsi->refresh()->status)->toBe(UserStatus::Disabled);
});

it('issues a new temporary password that unlocks the account and kills its sessions', function () {
    $cible = userWithRole(Role::Praticien, ['failed_login_attempts' => 5, 'locked_until' => now()->addMinutes(10)]);
    ouvrirSessionDe($cible);

    $reponse = $this->actingAs($this->admin)->post(route('administratif.comptes.temporary-password', $cible));

    $motDePasse = null;
    $reponse->assertOk()->assertInertia(function (Assert $page) use (&$motDePasse) {
        $page->component('administratif/comptes/mot-de-passe');
        $motDePasse = $page->toArray()['props']['motDePasse'];
    });
    $cible->refresh();

    expect(Hash::check($motDePasse, $cible->password))->toBeTrue()
        ->and($cible->must_change_password)->toBeTrue()
        ->and($cible->failed_login_attempts)->toBe(0)
        ->and($cible->locked_until)->toBeNull()
        ->and(sessionsOuvertes($cible))->toBe(0)
        ->and(AuditLog::where('action', 'account.temporary_password_issued')->sole()->context)->not->toHaveKey('password');
});

// Spec SP5 R2 : l'administratif ne doit pas pouvoir prendre un compte qui donne accès au contenu médical.
it('refuses a temporary password that would let the staff take over an account', function (string $cas) {
    [$cible, $message, $motif] = match ($cas) {
        'patient' => [
            userWithRole(Role::Patient, ['two_factor_confirmed_at' => now()]),
            'Un patient réinitialise son mot de passe par email ou reçoit un nouveau code d’activation à l’accueil.',
            'patient',
        ],
        'personnel sans second facteur' => [
            userWithRole(Role::Praticien, ['two_factor_confirmed_at' => null]),
            'Le second facteur de ce compte n’est pas enrôlé : le titulaire réinitialise son mot de passe par email.',
            'second_facteur_absent',
        ],
    };
    $cible->forceFill(['failed_login_attempts' => 5, 'locked_until' => now()->addMinutes(10)])->save();
    ouvrirSessionDe($cible);
    $empreinte = $cible->password;

    $this->actingAs($this->admin)->from(route('administratif.comptes.index'))
        ->post(route('administratif.comptes.temporary-password', $cible))
        ->assertRedirect(route('administratif.comptes.index'))
        ->assertSessionHasErrors(['compte' => $message]);
    $cible->refresh();
    $trace = AuditLog::where('action', 'account.temporary_password_issued')->sole();

    expect($cible->password)->toBe($empreinte)
        ->and($cible->must_change_password)->toBeFalse()
        ->and($cible->failed_login_attempts)->toBe(5)
        ->and($cible->locked_until)->not->toBeNull()
        ->and(sessionsOuvertes($cible))->toBe(1)
        ->and($trace->result->value)->toBe('denied')
        ->and($trace->context)->toEqual(['user_id' => $cible->id, 'motif' => $motif]);
})->with(['patient', 'personnel sans second facteur']);

it('still issues a temporary password to an account without role', function () {
    $cible = User::factory()->create(['must_change_password' => true]);

    $this->actingAs($this->admin)->post(route('administratif.comptes.temporary-password', $cible))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('administratif/comptes/mot-de-passe')->has('motDePasse'));
});

it('offers the temporary password only where it is allowed', function () {
    userWithRole(Role::Patient, ['email' => 'patient@mail.tn']);
    userWithRole(Role::Praticien, ['email' => 'sans-mfa@clinique.tn', 'two_factor_confirmed_at' => null]);
    userWithRole(Role::Praticien, ['email' => 'avec-mfa@clinique.tn']);
    User::factory()->create(['email' => 'nouveau@clinique.tn']);

    $this->actingAs($this->admin)->get(route('administratif.comptes.index'))
        ->assertInertia(fn (Assert $page) => $page->where('comptes.data', fn ($comptes) => collect($comptes)
            ->pluck('motDePasseTemporaire', 'email')
            ->only(['patient@mail.tn', 'sans-mfa@clinique.tn', 'avec-mfa@clinique.tn', 'nouveau@clinique.tn'])
            ->sortKeys()
            ->all() === ['avec-mfa@clinique.tn' => true, 'nouveau@clinique.tn' => true, 'patient@mail.tn' => false, 'sans-mfa@clinique.tn' => false]));
});

it('lists accounts with search and filters', function () {
    userWithRole(Role::Praticien, ['name' => 'Sami Kefi', 'email' => 'sami@clinique.tn']);
    userWithRole(Role::Patient, ['name' => 'Nadia Preuve', 'email' => 'nadia@mail.tn']);

    $this->actingAs($this->admin)->get(route('administratif.comptes.index', ['recherche' => 'kefi']))
        ->assertInertia(fn (Assert $page) => $page->has('comptes.data', 1)->where('comptes.data.0.email', 'sami@clinique.tn'));

    $this->actingAs($this->admin)->get(route('administratif.comptes.index', ['role' => 'patient']))
        ->assertInertia(fn (Assert $page) => $page->has('comptes.data', 1)->where('comptes.data.0.email', 'nadia@mail.tn'));
});

it('forbids accounts screens to every other role', function (Role $role) {
    $cible = userWithRole(Role::Praticien);
    $autre = userWithRole($role);

    $this->actingAs($autre)->get(route('administratif.comptes.index'))->assertForbidden();
    $this->actingAs($autre)->post(route('administratif.comptes.store'), ['name' => 'X', 'email' => 'x@clinique.tn'])->assertForbidden();
    $this->actingAs($autre)->post(route('administratif.comptes.deactivate', $cible))->assertForbidden();
})->with([Role::Praticien, Role::Patient, Role::Dsi]);

it('keeps the temporary password page out of the browser cache', function () {
    $this->actingAs($this->admin)->post(route('administratif.comptes.store'), ['name' => 'Rim', 'email' => 'rim@clinique.tn'])
        ->assertHeader('Cache-Control', 'no-store, private');
});

// Spec SP5 R5 : le client Inertia réaffiche une page depuis l'historique sans la redemander. La page du mot de passe
// y est chiffrée, et la liste (cible du lien « Retour aux comptes ») efface la clé : « Précédent » redemande au serveur.
it('keeps the temporary password out of the browser history', function () {
    $cible = userWithRole(Role::Praticien);

    expect($this->actingAs($this->admin)->post(route('administratif.comptes.store'), ['name' => 'Rim', 'email' => 'rim@clinique.tn'])->inertiaPage())
        ->toHaveKey('encryptHistory', true)
        ->and($this->actingAs($this->admin)->post(route('administratif.comptes.temporary-password', $cible))->inertiaPage())
        ->toHaveKey('encryptHistory', true)
        ->and($this->actingAs($this->admin)->get(route('administratif.comptes.index'))->inertiaPage())
        ->toHaveKey('clearHistory', true);
});

// Démonstration du lot A : recharger la page du mot de passe temporaire ne doit ni échouer ni le réafficher.
it('sends a reload of the temporary password page back to the list', function () {
    $cible = userWithRole(Role::Praticien);
    $empreinte = $cible->password;

    $this->actingAs($this->admin)->get("/administratif/comptes/{$cible->id}/mot-de-passe")
        ->assertRedirect(route('administratif.comptes.index'));

    expect($cible->refresh()->password)->toBe($empreinte);
});

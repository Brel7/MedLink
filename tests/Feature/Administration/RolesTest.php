<?php

use App\Administration\DernierDsi;
use App\Administration\GestionComptes;
use App\Administration\GestionRoles;
use App\Administration\ReauthentificationTotp;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/** DSI-01, spec SP5 R1 à R4 et R7 : rôles et MFA gérés par le DSI, après ré-authentification. */
beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->dsi = userWithRole(Role::Dsi);
    $this->confirme = [ReauthentificationTotp::SESSION => now()->getTimestamp()];
    $this->ouvrirSession = fn (User $user) => DB::table('sessions')->insert([
        'id' => 'roles-'.$user->id.'-'.uniqid(), 'user_id' => $user->id, 'ip_address' => '10.0.0.1',
        'user_agent' => 'Pest', 'payload' => '', 'last_activity' => now()->getTimestamp(),
    ]);
});

it('assigns a role after reauth, kills the sessions and forces MFA enrolment', function () {
    $cible = User::factory()->create();
    ($this->ouvrirSession)($cible);

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.assign', $cible), ['role' => 'praticien'])
        ->assertRedirect();

    expect($cible->refresh()->getRoleNames()->all())->toBe(['praticien'])
        ->and(DB::table('sessions')->where('user_id', $cible->id)->count())->toBe(0)
        ->and(AuditLog::where('action', 'role.assigned')->sole()->context)
        ->toMatchArray(['user_id' => $cible->id, 'role' => 'praticien', 'ancien_role' => null]);

    $this->actingAs($cible)->get('/praticien')->assertRedirect(route('security.mfa.forced'));
});

it('replaces a role rather than adding one', function () {
    $cible = userWithRole(Role::Administratif);

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.assign', $cible), ['role' => 'praticien']);

    expect($cible->refresh()->getRoleNames()->all())->toBe(['praticien'])
        ->and(AuditLog::where('action', 'role.assigned')->sole()->context)->toMatchArray(['ancien_role' => 'administratif']);
});

// Spec SP5 R2 : tant que le titulaire n'a pas remplacé le mot de passe temporaire que l'administratif connaît,
// un rôle donnerait à ce dernier un accès qu'il n'a pas à avoir.
it('refuses to assign a role before the holder\'s first login', function () {
    $cible = User::factory()->create(['must_change_password' => true]);
    ($this->ouvrirSession)($cible);

    $this->actingAs($this->dsi)->withSession($this->confirme)->from(route('dsi.roles.index'))
        ->post(route('dsi.roles.assign', $cible), ['role' => 'praticien'])
        ->assertRedirect(route('dsi.roles.index'))
        ->assertSessionHasErrors(['role' => 'Le titulaire n’a pas encore changé son mot de passe temporaire : attribuez le rôle après sa première connexion.']);
    $trace = AuditLog::where('action', 'role.assigned')->sole();

    expect($cible->refresh()->getRoleNames())->toBeEmpty()
        ->and(DB::table('sessions')->where('user_id', $cible->id)->count())->toBe(1)
        ->and($trace->result->value)->toBe('denied')
        ->and($trace->context)->toEqual(['user_id' => $cible->id, 'role' => 'praticien', 'motif' => 'premiere_connexion_attendue']);
});

it('flags the accounts still waiting for their first login', function () {
    User::factory()->create(['email' => 'attente@clinique.tn', 'must_change_password' => true]);
    User::factory()->create(['email' => 'pret@clinique.tn']);

    $this->actingAs($this->dsi)->get(route('dsi.roles.index'))
        ->assertInertia(fn (Assert $page) => $page->where('comptes', fn ($comptes) => collect($comptes)
            ->pluck('premiereConnexionAttendue', 'email')
            ->only(['attente@clinique.tn', 'pret@clinique.tn'])
            ->sortKeys()
            ->all() === ['attente@clinique.tn' => true, 'pret@clinique.tn' => false]));
});

it('refuses the patient role, an unknown role or a forged field', function (mixed $role) {
    $cible = User::factory()->create();

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.assign', $cible), ['role' => $role])
        ->assertSessionHasErrors('role');

    expect($cible->refresh()->getRoleNames())->toBeEmpty();
})->with(['patient', 'root', '', [['dsi']]]);

it('refuses to touch a patient account', function () {
    $patient = userWithRole(Role::Patient);

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.assign', $patient), ['role' => 'praticien'])->assertForbidden();
    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.reset-mfa', $patient))->assertForbidden();

    expect($patient->refresh()->getRoleNames()->all())->toBe(['patient']);
});

it('refuses to change one\'s own role or reset one\'s own MFA', function () {
    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.assign', $this->dsi), ['role' => 'administratif'])->assertForbidden();
    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.revoke', $this->dsi))->assertForbidden();
    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.reset-mfa', $this->dsi))->assertForbidden();

    expect($this->dsi->refresh()->getRoleNames()->all())->toBe(['dsi'])
        ->and($this->dsi->two_factor_confirmed_at)->not->toBeNull();
});

it('revokes a role, leaving the account waiting for a new one', function () {
    $cible = userWithRole(Role::Praticien);

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.revoke', $cible))->assertRedirect();

    expect($cible->refresh()->getRoleNames())->toBeEmpty()
        ->and(AuditLog::where('action', 'role.revoked')->sole()->context)->toMatchArray(['user_id' => $cible->id, 'ancien_role' => 'praticien']);
    $this->actingAs($cible)->get('/dashboard')->assertRedirect(route('compte.en-attente'));
});

it('keeps at least one active DSI, counting only active accounts', function () {
    $seul = userWithRole(Role::Dsi);
    userWithRole(Role::Dsi, ['status' => UserStatus::Disabled]);
    $this->dsi->forceFill(['status' => UserStatus::Disabled])->save();

    expect(fn () => DB::transaction(fn () => DernierDsi::proteger($seul)))->toThrow(AuthorizationException::class);

    // Avec un second DSI actif, le retrait redevient possible.
    $this->dsi->forceFill(['status' => UserStatus::Active])->save();
    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.revoke', $seul))->assertRedirect();

    expect($seul->refresh()->getRoleNames())->toBeEmpty();
});

// Spec SP5 R3 : deux actions simultanées ne doivent pas retirer chacune « l'avant-dernier » DSI.
// Une autre connexion, hors de la transaction du test, détient le verrou commun : l'action doit l'attendre.
it('waits for the common last-DSI lock before any change that could remove an active DSI', function (string $action) {
    $autre = userWithRole(Role::Dsi);
    $admin = userWithRole(Role::Administratif);
    $actions = [
        'retrait du rôle' => fn () => app(GestionRoles::class)->retirer($autre, $this->dsi),
        'autre rôle' => fn () => app(GestionRoles::class)->attribuer($autre, Role::Praticien, $this->dsi),
        'désactivation' => fn () => app(GestionComptes::class)->desactiver($autre, $admin),
    ];

    config(['database.connections.concurrente' => config('database.connections.'.config('database.default'))]);
    $concurrente = DB::connection('concurrente');
    $concurrente->statement("select pg_advisory_lock(hashtext('medlink.dernier_dsi'))");
    DB::unprepared("set local lock_timeout = '200ms'");

    try {
        expect($actions[$action])->toThrow(QueryException::class, 'lock timeout');
    } finally {
        $concurrente->statement("select pg_advisory_unlock(hashtext('medlink.dernier_dsi'))");
        DB::purge('concurrente');
    }

    expect($autre->refresh()->getRoleNames()->all())->toBe(['dsi'])
        ->and($autre->status)->toBe(UserStatus::Active);
})->with(['retrait du rôle', 'autre rôle', 'désactivation']);

it('reads the target role again under the lock', function () {
    $cible = userWithRole(Role::Praticien);
    $perime = User::with('roles')->findOrFail($cible->id);
    // Entre l'affichage et l'action, le compte est devenu le seul DSI actif.
    $cible->syncRoles([Role::Dsi->value]);
    $this->dsi->forceFill(['status' => UserStatus::Disabled])->save();

    expect(fn () => app(GestionRoles::class)->attribuer($perime, Role::Praticien, $this->dsi))
        ->toThrow(AuthorizationException::class);
    expect(fn () => app(GestionRoles::class)->retirer(User::with('roles')->findOrFail($cible->id)->setRelation('roles', collect()), $this->dsi))
        ->toThrow(AuthorizationException::class);

    expect($cible->refresh()->getRoleNames()->all())->toBe(['dsi']);
});

it('refuses the second of two crossed removals', function () {
    $autre = userWithRole(Role::Dsi);
    $admin = userWithRole(Role::Administratif);

    // Le DSI A retire le rôle de B, puis B (dont la requête était déjà partie) retire celui de A.
    app(GestionRoles::class)->retirer($autre, $this->dsi);

    expect(fn () => app(GestionRoles::class)->retirer($this->dsi, $autre))->toThrow(AuthorizationException::class)
        ->and(fn () => app(GestionComptes::class)->desactiver($this->dsi, $admin))->toThrow(AuthorizationException::class)
        ->and($this->dsi->refresh()->getRoleNames()->all())->toBe(['dsi'])
        ->and($this->dsi->status)->toBe(UserStatus::Active);
});

it('resets MFA and logs it without any secret', function () {
    $cible = userWithRole(Role::Praticien, [
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['code-secours-1'])),
    ]);
    ($this->ouvrirSession)($cible);

    $this->actingAs($this->dsi)->withSession($this->confirme)
        ->post(route('dsi.roles.reset-mfa', $cible))->assertRedirect();
    $cible->refresh();

    expect($cible->two_factor_secret)->toBeNull()
        ->and($cible->two_factor_recovery_codes)->toBeNull()
        ->and($cible->two_factor_confirmed_at)->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $cible->id)->count())->toBe(0)
        ->and(AuditLog::where('action', 'mfa.reset')->sole()->context)->toBe(['user_id' => $cible->id]);
});

it('asks for the code before any write', function () {
    $cible = User::factory()->create();

    $this->actingAs($this->dsi)->post(route('dsi.roles.assign', $cible), ['role' => 'praticien'])
        ->assertRedirect(route('dsi.reauth.show'));

    expect($cible->refresh()->getRoleNames())->toBeEmpty();
});

it('lists staff accounts with their role and MFA state, never patients', function () {
    userWithRole(Role::Praticien, ['email' => 'praticien@clinique.tn']);
    userWithRole(Role::Patient, ['email' => 'patient@mail.tn']);
    User::factory()->create(['email' => 'nouveau@clinique.tn']);

    $this->actingAs($this->dsi)->get(route('dsi.roles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dsi/roles/index')
            ->where('comptes', fn ($comptes) => collect($comptes)->pluck('email')->contains('praticien@clinique.tn')
                && collect($comptes)->pluck('email')->contains('nouveau@clinique.tn')
                && ! collect($comptes)->pluck('email')->contains('patient@mail.tn')));
});

it('forbids the screen to every other role', function (Role $role) {
    $cible = User::factory()->create();
    $autre = userWithRole($role);

    $this->actingAs($autre)->get(route('dsi.roles.index'))->assertForbidden();
    $this->actingAs($autre)->withSession($this->confirme)
        ->post(route('dsi.roles.assign', $cible), ['role' => 'praticien'])->assertForbidden();
})->with([Role::Administratif, Role::Praticien, Role::Patient]);

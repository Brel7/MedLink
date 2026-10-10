<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function staff(Role $role = Role::Praticien, bool $withMfa = false): User
{
    $secret = app(Google2FA::class)->generateSecretKey();
    $user = User::factory()->create([
        'two_factor_secret' => $withMfa ? encrypt($secret) : null,
        'two_factor_recovery_codes' => $withMfa ? encrypt(json_encode(['code-secours-1', 'code-secours-2'])) : null,
        'two_factor_confirmed_at' => $withMfa ? now() : null,
    ]);
    $user->assignRole($role->value);

    return $user;
}

function currentOtp(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
}

it('forces staff without MFA to the enrollment page', function (Role $role) {
    $user = staff($role);

    $this->actingAs($user)->get("/{$role->value}")->assertRedirect(route('security.mfa.forced'));
    $this->get(route('profile.edit'))->assertRedirect(route('security.mfa.forced'));
    $this->get(route('security.mfa.forced'))->assertRedirect(route('password.confirm'));
    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.mfa.forced'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('security/forced-mfa')->where('enrolled', false));
    $this->post(route('logout'))->assertRedirect();
})->with([Role::Praticien, Role::Administratif, Role::Dsi]);

it('lets staff reach the 2FA setup endpoints while enrolling', function () {
    $user = staff();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.enable'))->assertRedirect();

    expect($user->fresh()->two_factor_secret)->not->toBeNull();
});

it('lets patients skip MFA', function () {
    $patient = User::factory()->create();
    $patient->assignRole(Role::Patient->value);

    $this->actingAs($patient)->get('/patient')->assertOk();
});

it('sends staff with MFA to their space', function () {
    $this->actingAs(staff(withMfa: true))->get('/praticien')->assertOk();
});

it('challenges users with confirmed 2FA', function () {
    $user = staff(withMfa: true);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));
    $this->assertGuest();

    $this->post(route('two-factor.login.store'), ['code' => currentOtp($user)])
        ->assertRedirect(route('praticien.dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('counts failed 2FA codes towards the lockout', function () {
    $user = staff(withMfa: true);

    foreach (range(1, 5) as $i) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('two-factor.login.store'), ['code' => '000000']);
    }

    expect($user->fresh()->isLocked())->toBeTrue()
        ->and(AuditLog::where('action', 'auth.2fa_failed')->count())->toBe(5)
        ->and(AuditLog::where('action', 'auth.locked')->count())->toBe(1);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.locked')]);
});

it('accepts a recovery code once', function () {
    $user = staff(withMfa: true);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'code-secours-1'])
        ->assertRedirect(route('praticien.dashboard'));
    expect(AuditLog::where('action', 'auth.2fa_recovery_used')->count())->toBe(1);

    $this->post(route('logout'));
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'code-secours-1']);
    $this->assertGuest();
});

it('forbids staff from disabling 2FA', function () {
    $user = staff(withMfa: true);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))->assertForbidden();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
});

it('lets patients disable 2FA and records it', function () {
    $patient = staff(Role::Patient, withMfa: true);
    $patient->syncRoles([Role::Patient->value]);

    $this->actingAs($patient)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))->assertRedirect();

    expect($patient->fresh()->two_factor_confirmed_at)->toBeNull()
        ->and(AuditLog::where('action', 'account.2fa_disabled')->count())->toBe(1);
});

it('records 2FA confirmation', function () {
    $user = staff();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->post(route('two-factor.enable'));

    $this->post(route('two-factor.confirm'), ['code' => currentOtp($user->fresh())])->assertRedirect();

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull()
        ->and(AuditLog::where('action', 'account.2fa_enabled')->count())->toBe(1);
    $this->get('/praticien')->assertOk();
});

it('records recovery codes regeneration', function () {
    $user = staff(withMfa: true);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('two-factor.regenerate-recovery-codes'))->assertRedirect();

    expect(AuditLog::where('action', 'account.recovery_codes_regenerated')->count())->toBe(1);
});

// Poste partagé (démonstration du sous-projet 5) : la page demandée avant la connexion n'est rouverte
// que si le compte qui se connecte y a accès ; sinon il arrive dans son propre espace, sans 403.
it('ignores a page of another role space remembered before a 2FA login', function () {
    $dsi = staff(Role::Dsi, withMfa: true);

    $this->get('/administratif/comptes')->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $dsi->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->post(route('two-factor.login.store'), ['code' => currentOtp($dsi)])
        ->assertRedirect(route('dsi.dashboard'));
    $this->assertAuthenticatedAs($dsi);
});

it('reopens a page of the own role space remembered before a 2FA login', function () {
    $dsi = staff(Role::Dsi, withMfa: true);

    $this->get('/dsi/roles')->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => $dsi->email, 'password' => 'password']);

    $this->post(route('two-factor.login.store'), ['code' => currentOtp($dsi)])
        ->assertRedirect('/dsi/roles');
});

it('ignores a page of another role space remembered before a login without 2FA', function () {
    $patient = User::factory()->create();
    $patient->assignRole(Role::Patient->value);

    $this->get('/praticien/agenda')->assertRedirect(route('login'));

    $this->post(route('login.store'), ['email' => $patient->email, 'password' => 'password'])
        ->assertRedirect(route('patient.dashboard'));
});

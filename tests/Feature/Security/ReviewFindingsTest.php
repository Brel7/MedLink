<?php

/**
 * Failles relevées par la relecture de sécurité finale de la branche (une section par constat).
 */

use App\Auth\LoginAttemptGuard;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Providers\FortifyServiceProvider;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

function staffWithTotp(): User
{
    $user = User::factory()->create([
        'two_factor_secret' => encrypt(app(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['secours-1'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $user->assignRole(Role::Praticien->value);

    return $user;
}

function validOtp(User $user): string
{
    return app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
}

// 1. Un compte verrouillé ne doit pas pouvoir terminer un challenge 2FA ouvert avant le verrouillage.
it('refuses a 2FA challenge for an account locked meanwhile', function () {
    $user = staffWithTotp();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $user->forceFill(['locked_until' => now()->addMinutes(15)])->save();

    $this->post(route('two-factor.login.store'), ['code' => validOtp($user)])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors(['email' => __('auth.locked')]);
    $this->assertGuest();
});

it('refuses a 2FA challenge for an account disabled meanwhile', function () {
    $user = staffWithTotp();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $user->forceFill(['status' => UserStatus::Disabled])->save();

    $this->post(route('two-factor.login.store'), ['code' => validOtp($user)])->assertRedirect(route('login'));
    $this->assertGuest();
});

it('expires a pending 2FA challenge after 5 minutes', function () {
    $user = staffWithTotp();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->travel(6)->minutes();

    $this->post(route('two-factor.login.store'), ['code' => validOtp($user)])->assertRedirect(route('login'));
    $this->assertGuest();
});

// 2. Pas d'énumération des comptes : ni par le temps de réponse, ni par le message de verrouillage.
it('does not compute a new hash for unknown emails', function () {
    expect(Hash::info(FortifyServiceProvider::DUMMY_HASH)['algoName'])->toBe('argon2id');

    Hash::spy();
    $this->post(route('login.store'), ['email' => 'inconnu@mail.tn', 'password' => 'x']);

    Hash::shouldNotHaveReceived('make');
    Hash::shouldHaveReceived('check')->once();
});

it('answers locked for unknown emails after 5 failures, like for real accounts', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('login.store'), ['email' => 'inconnu@mail.tn', 'password' => "x{$i}"])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    $this->post(route('login.store'), ['email' => 'Inconnu@Mail.tn', 'password' => 'x'])
        ->assertSessionHasErrors(['email' => __('auth.locked')]);
});

// 3. Le verrouillage ne doit pas dépendre d'un compteur lu en mémoire (requêtes concurrentes).
it('locks after 5 failures even when each failure comes from a stale model', function () {
    $user = User::factory()->create();
    $stale = collect(range(1, 5))->map(fn () => User::find($user->id));

    $stale->each(fn (User $copy) => app(LoginAttemptGuard::class)->registerFailure($copy));

    expect($user->fresh()->isLocked())->toBeTrue();
});

it('re-checks the lock after the password check', function () {
    $user = User::factory()->create(['email' => 'amel@mail.tn']);

    // Fortify appelle deux fois la vérification (détection 2FA, puis connexion). Le verrouillage est posé
    // par une requête concurrente pendant le DERNIER calcul de hachage, juste avant la connexion.
    $calls = 0;
    Hash::partialMock()->shouldReceive('check')->andReturnUsing(function () use ($user, &$calls) {
        if (++$calls === 2) {
            User::whereKey($user->id)->update(['locked_until' => now()->addMinutes(15)]);
        }

        return true;
    });

    $this->post(route('login.store'), ['email' => 'amel@mail.tn', 'password' => 'password'])
        ->assertSessionHasErrors(['email' => __('auth.locked')]);
    $this->assertGuest();
});

// 4. Confirmation d'un email devenu indisponible : message neutre, jamais d'erreur 500.
it('handles an email taken between request and confirmation', function () {
    $user = User::factory()->create(['email' => 'ancienne@mail.tn', 'pending_email' => 'x@mail.tn']);
    User::factory()->create(['email' => 'x@mail.tn']);

    $url = URL::temporarySignedRoute('settings.email.confirm', now()->addHour(), ['hash' => sha1('x@mail.tn')]);

    $this->actingAs($user)->get($url)
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors(['email' => __('activation.email_unavailable')]);

    expect($user->fresh()->email)->toBe('ancienne@mail.tn')
        ->and($user->fresh()->pending_email)->toBeNull();
});

// 5. Mot de passe temporaire : aucun accès, y compris aux paramètres, avant son remplacement.
it('blocks settings until the temporary password is replaced', function () {
    $user = User::factory()->create(['must_change_password' => true, 'two_factor_confirmed_at' => now()]);
    $user->assignRole(Role::Administratif->value);

    $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('security.password.forced'));
    $this->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('settings.email.request'), ['email' => 'pirate@mail.tn'])
        ->assertRedirect(route('security.password.forced'));

    expect($user->fresh()->pending_email)->toBeNull();
});

// 6. Confirmation de mot de passe : limitée, journalisée et comptée dans le verrouillage.
it('throttles, records and counts failed password confirmations', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    foreach (range(1, 5) as $i) {
        $this->post(route('password.confirm.store'), ['password' => "mauvais-{$i}"])->assertSessionHasErrors('password');
    }

    $this->post(route('password.confirm.store'), ['password' => 'password'])->assertStatus(429);

    expect(AuditLog::where('action', 'auth.password_confirm_failed')->count())->toBe(5)
        ->and($user->fresh()->isLocked())->toBeTrue();
});

// 7. Réinitialisation du mot de passe : limitée par IP.
it('throttles password reset requests per IP', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('password.email'), ['email' => "personne{$i}@mail.tn"])->assertStatus(302);
    }

    $this->post(route('password.email'), ['email' => 'autre@mail.tn'])->assertStatus(429);
});

// 8. Le journal inaltérable ne doit jamais conserver un mot de passe saisi par erreur dans le champ email.
it('masks unknown identifiers in the audit log', function () {
    $this->post(route('login.store'), ['email' => 'Sousse-2026!MonMotDePasse', 'password' => 'x']);
    $this->post(route('login.store'), ['email' => 'inconnu@mail.tn', 'password' => 'x']);

    $contexts = AuditLog::where('action', 'auth.login_failed')->pluck('context');

    expect(json_encode($contexts))->not->toContain('MonMotDePasse')
        ->and($contexts->pluck('email')->all())->toBe(['s***', 'i***@mail.tn']);
});

<?php

use App\Activation\ActivationCodeIssuer;
use App\Activation\ActivationFailed;
use App\Activation\ActivationService;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

const STRONG_PASSWORD = 'Sousse-2026!Clinique';

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    Notification::fake();
});

/**
 * @return array{0: Patient, 1: string}
 */
function issuedPatient(): array
{
    $patient = Patient::factory()->create(['record_number' => 'ML-000123', 'birth_date' => '1990-05-14']);

    return [$patient, app(ActivationCodeIssuer::class)->issue($patient)];
}

function verifyCode(string $code, string $record = 'ML-000123', string $birth = '1990-05-14', string $ip = '10.0.0.1')
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(route('activation.verify'), ['record_number' => $record, 'birth_date' => $birth, 'code' => $code]);
}

function completeAccount(array $overrides = [])
{
    return test()->post(route('activation.complete'), array_merge([
        'email' => 'amel@mail.tn',
        'password' => STRONG_PASSWORD,
        'password_confirmation' => STRONG_PASSWORD,
        'consent' => true,
    ], $overrides));
}

it('shows the activation page to guests', function () {
    $this->get(route('activation.show'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('activation/verify'));
});

it('activates an account end to end', function () {
    [$patient, $code] = issuedPatient();

    verifyCode($code)->assertRedirect(route('activation.account'));
    $this->get(route('activation.account'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('activation/create-account')->where('consentVersion', '2026-10'));

    completeAccount(['email' => ' Amel@Mail.TN '])->assertRedirect(route('verification.notice'));

    $user = User::where('email', 'amel@mail.tn')->sole();
    expect($user->status)->toBe(UserStatus::Pending)
        ->and($user->hasRole(Role::Patient->value))->toBeTrue()
        ->and($user->name)->toBe($patient->first_name.' '.$patient->last_name);

    $patient->refresh();
    expect($patient->user_id)->toBe($user->id)
        ->and($patient->consent_version)->toBe('2026-10')
        ->and($patient->consent_at)->not->toBeNull()
        ->and($patient->activationCodes()->sole()->used_at)->not->toBeNull();

    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, VerifyEmail::class);
    expect(AuditLog::where('action', 'activation.completed')->count())->toBe(1);
});

it('returns the same neutral error for every failure cause', function (Closure $scenario) {
    [$patient, $code] = issuedPatient();

    [$record, $birth, $input] = $scenario($patient, $code);

    verifyCode($input, $record, $birth)->assertSessionHasErrors(['code' => __('activation.failed')]);

    $log = AuditLog::where('action', 'activation.failed')->sole();
    expect($log->result->value)->toBe('failed')
        ->and($log->context)->toHaveKey('record_number');
})->with([
    'dossier inconnu' => [fn ($p, $c) => ['ML-999999', '1990-05-14', $c]],
    'mauvaise date' => [fn ($p, $c) => ['ML-000123', '1990-05-15', $c]],
    'mauvais code' => [fn ($p, $c) => ['ML-000123', '1990-05-14', 'AAAAA-AAAAA']],
    'code expiré' => [function ($p, $c) {
        test()->travel(8)->days();

        return ['ML-000123', '1990-05-14', $c];
    }],
    'dossier déjà activé' => [function ($p, $c) {
        $p->update(['user_id' => User::factory()->create()->id]);

        return ['ML-000123', '1990-05-14', $c];
    }],
]);

it('invalidates the code after 5 wrong attempts', function () {
    [, $code] = issuedPatient();

    foreach (range(1, 5) as $i) {
        verifyCode('AAAAA-AAAAA', ip: "10.0.1.{$i}")->assertSessionHasErrors('code');
    }

    verifyCode($code, ip: '10.0.2.1')->assertSessionHasErrors(['code' => __('activation.failed')]);
});

it('throttles verification to 5 per 15 minutes', function () {
    issuedPatient();

    foreach (range(1, 5) as $i) {
        verifyCode('AAAAA-AAAAA')->assertStatus(302);
    }

    verifyCode('AAAAA-AAAAA')->assertStatus(429);
});

it('normalizes record number and code input', function () {
    [, $code] = issuedPatient();

    verifyCode(strtolower(str_replace('-', ' ', $code)), ' ml-000123 ')->assertRedirect(route('activation.account'));
});

it('returns the neutral error for an invalid birth date', function (string $birth) {
    [, $code] = issuedPatient();

    verifyCode($code, birth: $birth)->assertStatus(302)->assertSessionHasErrors(['code' => __('activation.failed')]);
})->with(['2024-02-31', 'abc', '14/05/1990']);

it('requires consent', function () {
    [, $code] = issuedPatient();
    verifyCode($code);

    completeAccount(['consent' => false])->assertSessionHasErrors('consent');

    expect(User::count())->toBe(0);
});

it('rejects a weak password', function () {
    [, $code] = issuedPatient();
    verifyCode($code);

    completeAccount(['password' => 'faible', 'password_confirmation' => 'faible'])->assertSessionHasErrors('password');
});

it('keeps the code usable when the email is already taken', function () {
    User::factory()->create(['email' => 'amel@mail.tn']);
    [$patient, $code] = issuedPatient();
    verifyCode($code);

    completeAccount()->assertSessionHasErrors(['email' => __('activation.email_unavailable')]);

    expect($patient->activationCodes()->sole()->used_at)->toBeNull()
        ->and($patient->fresh()->user_id)->toBeNull();
});

it('rejects a second completion with the same verified code', function () {
    [$patient, $code] = issuedPatient();
    $verified = app(ActivationService::class)->verify('ML-000123', '1990-05-14', $code);

    app(ActivationService::class)->complete($verified->id, 'amel@mail.tn', STRONG_PASSWORD);

    expect(fn () => app(ActivationService::class)->complete($verified->id, 'autre@mail.tn', STRONG_PASSWORD))
        ->toThrow(ActivationFailed::class);
    expect(User::count())->toBe(1);
});

it('expires the verified step after 15 minutes', function () {
    [, $code] = issuedPatient();
    verifyCode($code);

    $this->travel(16)->minutes();

    $this->get(route('activation.account'))->assertRedirect(route('activation.show'));
    completeAccount()->assertRedirect(route('activation.show'));
    expect(User::count())->toBe(0);
});

it('requires the verification step before choosing credentials', function () {
    $this->get(route('activation.account'))->assertRedirect(route('activation.show'));
});

it('activates the user when the email is verified', function () {
    $user = User::factory()->unverified()->create(['status' => UserStatus::Pending]);

    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($url);

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and(AuditLog::where('action', 'account.email_verified')->count())->toBe(1);
});

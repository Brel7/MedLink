<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(fn () => Notification::fake());

function insertSession(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.1',
        'user_agent' => 'Pest', 'payload' => '', 'last_activity' => now()->getTimestamp(),
    ]);
}

it('shows the same message for known and unknown emails', function () {
    User::factory()->create(['email' => 'amel@mail.tn']);

    $known = $this->post(route('password.email'), ['email' => 'amel@mail.tn']);
    $unknown = $this->post(route('password.email'), ['email' => 'inconnu@mail.tn']);

    $known->assertSessionHas('status', __('passwords.sent_neutral'))->assertSessionHasNoErrors();
    $unknown->assertSessionHas('status', __('passwords.sent_neutral'))->assertSessionHasNoErrors();
});

it('expires the reset link after 30 minutes', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->travel(31)->minutes();

    $this->post(route('password.update'), [
        'token' => $token, 'email' => $user->email,
        'password' => 'Sousse-2026!Clinique', 'password_confirmation' => 'Sousse-2026!Clinique',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('Sousse-2026!Clinique', $user->fresh()->password))->toBeFalse();
});

it('revokes all sessions and clears the lockout on reset', function () {
    $user = User::factory()->create(['locked_until' => now()->addMinutes(10), 'failed_login_attempts' => 3]);
    insertSession($user, 'session-a');
    insertSession($user, 'session-b');
    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token, 'email' => $user->email,
        'password' => 'Sousse-2026!Clinique', 'password_confirmation' => 'Sousse-2026!Clinique',
    ])->assertSessionHasNoErrors();

    $user->refresh();
    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->locked_until)->toBeNull()
        ->and($user->failed_login_attempts)->toBe(0)
        ->and(Hash::check('Sousse-2026!Clinique', $user->password))->toBeTrue()
        ->and(AuditLog::where('action', 'auth.password_reset')->where('subject_id', (string) $user->id)->count())->toBe(1);
});

it('rejects a weak new password', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    $this->post(route('password.update'), [
        'token' => $token, 'email' => $user->email, 'password' => 'faible', 'password_confirmation' => 'faible',
    ])->assertSessionHasErrors('password');
});

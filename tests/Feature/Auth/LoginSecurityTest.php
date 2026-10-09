<?php

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountLockedNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

function attemptLogin(string $email, string $password = 'password', string $ip = '10.0.0.1', array $extra = [])
{
    return test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->post(route('login.store'), ['email' => $email, 'password' => $password, ...$extra]);
}

it('logs in an active user and records it', function () {
    $user = User::factory()->create(['email' => 'amel@mail.tn']);
    $sessionBefore = session()->getId();

    attemptLogin('amel@mail.tn')->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($sessionBefore)
        ->and($user->fresh()->last_login_at)->not->toBeNull()
        ->and(session('auth.logged_in_at'))->toBeInt()
        ->and(AuditLog::where('action', 'auth.login')->where('user_id', $user->id)->count())->toBe(1);
});

it('shows a generic error for unknown email and wrong password', function () {
    User::factory()->create(['email' => 'amel@mail.tn']);

    attemptLogin('inconnu@mail.tn')->assertSessionHasErrors(['email' => __('auth.failed')]);
    attemptLogin('amel@mail.tn', 'mauvais')->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
    $unknown = AuditLog::where('action', 'auth.login_failed')->whereNull('subject_id')->sole();
    expect($unknown->context)->toBe(['email' => 'inconnu@mail.tn', 'reason' => 'unknown_user'])
        ->and(AuditLog::where('action', 'auth.login_failed')->count())->toBe(2);
});

it('locks the account for 15 minutes after 5 failures', function () {
    $user = User::factory()->create(['email' => 'amel@mail.tn']);

    foreach (range(1, 5) as $i) {
        attemptLogin('amel@mail.tn', 'mauvais');
    }

    attemptLogin('amel@mail.tn')->assertSessionHasErrors(['email' => __('auth.locked')]);
    $this->assertGuest();
    Notification::assertSentToTimes($user, AccountLockedNotification::class, 1);
    expect(AuditLog::where('action', 'auth.locked')->count())->toBe(1)
        ->and($user->fresh()->isLocked())->toBeTrue();

    $this->travel(16)->minutes();

    attemptLogin('amel@mail.tn')->assertRedirect();
    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->failed_login_attempts)->toBe(0);
});

it('normalizes email case for login and lockout', function () {
    $user = User::factory()->create(['email' => 'amel@mail.tn']);

    attemptLogin('AMEL@mail.tn', 'mauvais');
    attemptLogin(' amel@mail.tn ', 'mauvais');
    attemptLogin('Amel@Mail.TN', 'mauvais');

    expect($user->fresh()->failed_login_attempts)->toBe(3);

    attemptLogin(' AMEL@MAIL.TN ')->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

it('refuses disabled accounts with the generic message', function () {
    User::factory()->create(['email' => 'amel@mail.tn', 'status' => UserStatus::Disabled]);

    attemptLogin('amel@mail.tn')->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
    expect(AuditLog::where('action', 'auth.login_failed')->sole()->context['reason'])->toBe('disabled');
});

it('lets pending users log in to verify their email', function () {
    $user = User::factory()->unverified()->create(['email' => 'amel@mail.tn', 'status' => UserStatus::Pending]);

    attemptLogin('amel@mail.tn')->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

it('rate limits per IP across accounts', function () {
    foreach (range(1, 20) as $i) {
        attemptLogin("inconnu{$i}@mail.tn", ip: '10.9.9.9');
    }

    attemptLogin('autre@mail.tn', ip: '10.9.9.9')->assertSessionHasErrors(['email' => __('auth.locked')]);
    attemptLogin('autre@mail.tn', ip: '10.9.9.10')->assertSessionHasErrors(['email' => __('auth.failed')]);
});

it('ignores remember me (sessions must expire)', function () {
    User::factory()->create(['email' => 'amel@mail.tn']);

    attemptLogin('amel@mail.tn', extra: ['remember' => 'on'])
        ->assertRedirect()
        ->assertCookieMissing(Auth::guard('web')->getRecallerName());
});

it('records logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect();

    $this->assertGuest();
    expect(AuditLog::where('action', 'auth.logout')->where('user_id', $user->id)->count())->toBe(1);
});

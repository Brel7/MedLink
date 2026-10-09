<?php

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\ConfirmNewEmailNotification;
use App\Notifications\EmailChangedNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

beforeEach(fn () => Notification::fake());

function sessionRow(User $user, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user->id, 'ip_address' => '10.0.0.1',
        'user_agent' => 'Pest', 'payload' => '', 'last_activity' => now()->getTimestamp(),
    ]);
}

function confirmed(User $user)
{
    return test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

it('changes password, revokes other sessions and records it', function () {
    $user = User::factory()->create();
    sessionRow($user, 'autre-appareil-1');
    sessionRow($user, 'autre-appareil-2');

    $this->actingAs($user)->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'Sousse-2026!Clinique',
        'password_confirmation' => 'Sousse-2026!Clinique',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('Sousse-2026!Clinique', $user->fresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->whereIn('id', ['autre-appareil-1', 'autre-appareil-2'])->count())->toBe(0)
        ->and(AuditLog::where('action', 'account.password_changed')->count())->toBe(1);
});

it('requires password confirmation before requesting an email change', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('settings.email.request'), ['email' => 'nouvelle@mail.tn'])
        ->assertRedirect(route('password.confirm'));
});

it('changes email only after confirming the new address', function () {
    $user = User::factory()->create(['email' => 'ancienne@mail.tn']);

    confirmed($user)->post(route('settings.email.request'), ['email' => ' Nouvelle@Mail.TN '])
        ->assertSessionHasNoErrors();

    expect($user->fresh()->email)->toBe('ancienne@mail.tn')
        ->and($user->fresh()->pending_email)->toBe('nouvelle@mail.tn');

    $url = null;
    Notification::assertSentOnDemand(ConfirmNewEmailNotification::class, function ($notification, $channels, AnonymousNotifiable $notifiable) use (&$url) {
        $url = $notification->url;

        return $notifiable->routes['mail'] === 'nouvelle@mail.tn';
    });

    $this->get($url)->assertRedirect(route('profile.edit'));

    $user->refresh();
    expect($user->email)->toBe('nouvelle@mail.tn')
        ->and($user->pending_email)->toBeNull()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(AuditLog::where('action', 'account.email_changed')->count())->toBe(1);
    Notification::assertSentOnDemand(EmailChangedNotification::class, fn ($n, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'ancienne@mail.tn');
});

it('rejects a tampered or expired confirmation link', function () {
    $user = User::factory()->create(['email' => 'ancienne@mail.tn', 'pending_email' => 'nouvelle@mail.tn']);

    $this->actingAs($user)->get(route('settings.email.confirm', ['hash' => sha1('nouvelle@mail.tn')]))->assertForbidden();

    $expired = URL::temporarySignedRoute('settings.email.confirm', now()->subMinute(), ['hash' => sha1('nouvelle@mail.tn')]);
    $this->get($expired)->assertForbidden();

    $wrongHash = URL::temporarySignedRoute('settings.email.confirm', now()->addHour(), ['hash' => sha1('autre@mail.tn')]);
    $this->get($wrongHash)->assertForbidden();

    expect($user->fresh()->email)->toBe('ancienne@mail.tn');
});

it('rejects an email already in use', function () {
    User::factory()->create(['email' => 'prise@mail.tn']);
    $user = User::factory()->create();

    confirmed($user)->post(route('settings.email.request'), ['email' => 'prise@mail.tn'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

it('keeps the identity read-only', function () {
    $user = User::factory()->create(['name' => 'Amel Ben Salah']);

    $this->actingAs($user)->patch('/settings/profile', ['name' => 'Autre Nom', 'email' => 'x@mail.tn'])
        ->assertMethodNotAllowed();

    expect($user->fresh()->name)->toBe('Amel Ben Salah');
});

it('deactivates a user and revokes all sessions', function () {
    $user = User::factory()->create();
    sessionRow($user, 'session-1');

    $user->deactivate();

    expect($user->fresh()->status)->toBe(UserStatus::Disabled)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(AuditLog::where('action', 'account.deactivated')->count())->toBe(1);
});

<?php

use App\Models\AuditLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function startedSession(): User
{
    $user = User::factory()->create();
    test()->actingAs($user)->withSession(['auth.logged_in_at' => now()->getTimestamp()]);

    return $user;
}

it('logs out after 8 hours even when active', function () {
    $user = startedSession();

    $this->travel(7)->hours();
    $this->get(route('profile.edit'))->assertOk();

    $this->travel(61)->minutes();
    $this->get(route('profile.edit'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', __('auth.session_expired'));

    $this->assertGuest();
    $log = AuditLog::where('action', 'auth.session_expired')->sole();
    expect($log->context)->toBe(['reason' => 'absolute'])
        ->and($log->subject_id)->toBe((string) $user->id);
});

it('does not extend the absolute lifetime on ping', function () {
    startedSession();

    $this->travel(479)->minutes();
    $this->post(route('session.ping'))->assertNoContent();

    $this->travel(2)->minutes();
    $this->post(route('session.ping'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('starts the absolute clock when it is missing', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('profile.edit'))->assertOk();

    expect(session('auth.logged_in_at'))->toBeInt();
});

it('requires authentication to ping', function () {
    $this->post(route('session.ping'))->assertRedirect(route('login'));
});

it('shares session timing with inertia', function () {
    startedSession();

    $this->get(route('profile.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('session.idleSeconds', 900)
        ->where('session.warningSeconds', 120));
});

it('shares no session timing with guests', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('session', null));
});

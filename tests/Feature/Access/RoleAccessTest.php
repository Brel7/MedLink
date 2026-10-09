<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->seed(RoleSeeder::class));

function userWithRole(Role $role, array $attributes = []): User
{
    $user = User::factory()->create([
        // Le personnel a déjà enrôlé sa MFA ici : la MFA forcée est testée à part (MfaTest).
        'two_factor_confirmed_at' => $role->requiresMfa() ? now() : null,
        ...$attributes,
    ]);
    $user->assignRole($role->value);

    return $user;
}

dataset('roles', fn () => Role::cases());

it('lets each role reach only its own space', function (Role $role) {
    $user = userWithRole($role);

    foreach (Role::cases() as $space) {
        $response = $this->actingAs($user)->get("/{$space->value}");

        $space === $role
            ? $response->assertOk()->assertInertia(fn (Assert $page) => $page->component("{$space->value}/dashboard"))
            : $response->assertForbidden();
    }

    $denied = AuditLog::where('action', 'access.denied')->where('user_id', $user->id)->get();
    expect($denied)->toHaveCount(3)
        ->and($denied->every(fn ($log) => $log->result->value === 'denied'))->toBeTrue()
        ->and($denied->pluck('context.path')->sort()->values()->all())
        ->toBe(collect(Role::cases())->reject(fn ($r) => $r === $role)->map(fn ($r) => $r->value)->sort()->values()->all());
})->with('roles');

it('redirects each role to its home after login', function (Role $role) {
    $user = userWithRole($role, ['email' => "{$role->value}@demo.medlink.tn"]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route($role->homeRoute()));
})->with([Role::Patient]);

it('sends /dashboard to the role home', function (Role $role) {
    $this->actingAs(userWithRole($role))->get(route('dashboard'))->assertRedirect(route($role->homeRoute()));
})->with('roles');

it('greets the user by full name, titles included', function () {
    $user = userWithRole(Role::Praticien, ['name' => 'Dr Mehdi Ben Ali']);

    $this->actingAs($user)->get('/praticien')
        ->assertInertia(fn (Assert $page) => $page->where('displayName', 'Dr Mehdi Ben Ali'));
});

it('forbids a user without any role', function () {
    $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertForbidden();
});

it('shares only the needed user fields with the browser', function () {
    $user = userWithRole(Role::Patient, ['failed_login_attempts' => 2]);

    $this->actingAs($user)->get('/patient')->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.role', 'patient')
        ->where('auth.user.roleLabel', 'Patient')
        ->missing('auth.user.failed_login_attempts')
        ->missing('auth.user.locked_until')
        ->missing('auth.user.status'));
});

it('logs out a disabled user on next request', function () {
    $user = userWithRole(Role::Patient);
    $this->actingAs($user);
    $user->update(['status' => UserStatus::Disabled]);

    $this->get('/patient')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('forces password change when flagged', function () {
    $user = userWithRole(Role::Administratif, ['must_change_password' => true]);

    $this->actingAs($user)->get('/administratif')->assertRedirect(route('security.password.forced'));
    $this->get(route('security.password.forced'))->assertOk();

    $this->put(route('security.password.forced.update'), [
        'current_password' => 'password',
        'password' => 'Sousse-2026!Clinique',
        'password_confirmation' => 'Sousse-2026!Clinique',
    ])->assertRedirect(route('dashboard'));

    expect($user->fresh()->must_change_password)->toBeFalse()
        ->and(AuditLog::where('action', 'account.password_changed')->count())->toBe(1);
    $this->get('/administratif')->assertOk();
});

it('rejects a forced password change with a wrong current password', function () {
    $user = userWithRole(Role::Administratif, ['must_change_password' => true]);

    $this->actingAs($user)->put(route('security.password.forced.update'), [
        'current_password' => 'mauvais',
        'password' => 'Sousse-2026!Clinique',
        'password_confirmation' => 'Sousse-2026!Clinique',
    ])->assertSessionHasErrors('current_password');

    expect($user->fresh()->must_change_password)->toBeTrue();
});

it('blocks unverified users from role spaces', function () {
    $user = userWithRole(Role::Patient, ['email_verified_at' => null, 'status' => UserStatus::Pending]);

    $this->actingAs($user)->get('/patient')->assertRedirect(route('verification.notice'));
});

it('lets a user update only their own account', function () {
    $user = userWithRole(Role::Patient);

    expect(Gate::forUser($user)->allows('update', $user))->toBeTrue()
        ->and(Gate::forUser(userWithRole(Role::Dsi))->allows('update', $user))->toBeFalse();
});

it('lets a patient view only their own record', function () {
    $owner = userWithRole(Role::Patient);
    $other = userWithRole(Role::Patient);
    $record = Patient::factory()->create(['user_id' => $owner->id]);

    expect(Gate::forUser($owner)->allows('view', $record))->toBeTrue()
        ->and(Gate::forUser($other)->allows('view', $record))->toBeFalse()
        ->and(Gate::forUser(userWithRole(Role::Dsi))->allows('view', $record))->toBeFalse()
        ->and(Gate::forUser(userWithRole(Role::Administratif))->allows('view', $record))->toBeFalse();
});

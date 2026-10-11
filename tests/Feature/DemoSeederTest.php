<?php

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoStaffSeeder;
use Illuminate\Support\Facades\Hash;

function withRole(Role $role)
{
    return User::role($role->value)->get();
}

it('seeds the demo accounts', function () {
    $this->seed(DatabaseSeeder::class);

    expect(withRole(Role::Dsi))->toHaveCount(1)
        ->and(withRole(Role::Administratif))->toHaveCount(3)
        ->and(withRole(Role::Administratif)->where('must_change_password', true))->toHaveCount(1)
        ->and(withRole(Role::Praticien))->toHaveCount(3)
        ->and(withRole(Role::Praticien)->whereNull('two_factor_confirmed_at'))->toHaveCount(1)
        ->and(withRole(Role::Patient))->toHaveCount(1);

    $patient = withRole(Role::Patient)->sole();
    expect($patient->status)->toBe(UserStatus::Active)
        ->and($patient->patient?->record_number)->toBe('ML-000100')
        ->and(Hash::check(DemoStaffSeeder::PASSWORD, $patient->password))->toBeTrue();

    expect(Patient::whereIn('record_number', ['ML-000101', 'ML-000102', 'ML-000103', 'ML-000104', 'ML-000105'])
        ->whereNull('user_id')->count())->toBe(5);
});

it('gives the enrolled staff a working TOTP secret', function () {
    $this->seed(DatabaseSeeder::class);

    $dsi = withRole(Role::Dsi)->sole();

    expect(decrypt($dsi->two_factor_secret))->toBe(DemoStaffSeeder::TOTP_SECRET)
        ->and($dsi->two_factor_confirmed_at)->not->toBeNull()
        ->and(json_decode(decrypt($dsi->two_factor_recovery_codes), true))->toHaveCount(8);
});

it('is idempotent', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    // Huit comptes de démonstration, plus le personnel sans rôle du back-office.
    expect(User::count())->toBe(9);
});

it('refuses to seed demo accounts in production', function () {
    app()->detectEnvironment(fn () => 'production');

    (new DemoStaffSeeder)->run();
})->throws(RuntimeException::class, 'interdits en production');

<?php

use App\Activation\ActivationCodeIssuer;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

it('issues a 10-char code from the unambiguous alphabet, hashed, valid 7 days', function () {
    $patient = Patient::factory()->create();

    $code = app(ActivationCodeIssuer::class)->issue($patient);

    expect($code)->toMatch('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{5}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{5}$/');

    $stored = $patient->activationCodes()->sole();
    expect(Hash::check(str_replace('-', '', $code), $stored->code_hash))->toBeTrue()
        ->and($stored->code_hash)->not->toContain(str_replace('-', '', $code))
        ->and($stored->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()))->toBeTrue()
        ->and($stored->isUsable())->toBeTrue();

    $log = AuditLog::where('action', 'activation.code_issued')->sole();
    expect($log->subject_id)->toBe((string) $patient->id)
        ->and(json_encode($log->context))->not->toContain(str_replace('-', '', $code));
});

it('invalidates previous codes when issuing a new one', function () {
    $patient = Patient::factory()->create();
    $issuer = app(ActivationCodeIssuer::class);

    $issuer->issue($patient);
    $issuer->issue($patient);

    expect($patient->activationCodes()->get()->filter->isUsable())->toHaveCount(1);
});

it('considers expired, used and exhausted codes unusable', function () {
    $patient = Patient::factory()->create();
    app(ActivationCodeIssuer::class)->issue($patient);
    $code = $patient->activationCodes()->sole();

    $this->travel(8)->days();
    expect($code->fresh()->isUsable())->toBeFalse();
    $this->travelBack();

    $code->update(['attempts' => 5]);
    expect($code->fresh()->isUsable())->toBeFalse();

    $code->update(['attempts' => 0, 'used_at' => now()]);
    expect($code->fresh()->isUsable())->toBeFalse();
});

it('stores patient identity encrypted', function () {
    $patient = Patient::factory()->create(['last_name' => 'Ben Salah', 'birth_date' => '1990-05-14']);

    $row = DB::table('patients')->where('id', $patient->id)->first();

    expect($row->last_name)->not->toContain('Ben Salah')
        ->and($row->birth_date)->not->toContain('1990')
        ->and($patient->fresh()->last_name)->toBe('Ben Salah')
        ->and($patient->fresh()->birth_date)->toBe('1990-05-14');
});

it('exposes the artisan command with normalized record numbers', function () {
    Patient::factory()->create(['record_number' => 'ML-000123']);

    $this->artisan('medlink:activation-code', ['record_number' => ' ml-000123 '])->assertSuccessful();
    $this->artisan('medlink:activation-code', ['record_number' => 'ML-999999'])->assertFailed();
});

it('refuses to issue a code for an already activated record', function () {
    Patient::factory()->for(User::factory())->create(['record_number' => 'ML-000124']);

    $this->artisan('medlink:activation-code', ['record_number' => 'ML-000124'])->assertFailed();
});

it('describes the roles', function () {
    expect(Role::Administratif->label())->toBe('Personnel administratif')
        ->and(Role::Dsi->label())->toBe('Administrateur (DSI)')
        ->and(Role::Patient->requiresMfa())->toBeFalse()
        ->and(Role::Praticien->requiresMfa())->toBeTrue()
        ->and(Role::Administratif->requiresMfa())->toBeTrue()
        ->and(Role::Dsi->requiresMfa())->toBeTrue()
        ->and(Role::Praticien->homeRoute())->toBe('praticien.dashboard');
});

it('reports the primary role and lock state of a user', function () {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create(['locked_until' => now()->addMinutes(5)]);
    $user->assignRole(Role::Praticien->value);

    expect($user->primaryRole())->toBe(Role::Praticien)
        ->and($user->isLocked())->toBeTrue()
        ->and($user->status)->toBe(UserStatus::Active);
});

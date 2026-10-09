<?php

use App\Audit\AuditResult;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

it('records an entry with the acting user and request metadata', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $log = audit()->record('auth.login', $user);

    expect($log->user_id)->toBe($user->id)
        ->and($log->action)->toBe('auth.login')
        ->and($log->result)->toBe(AuditResult::Success)
        ->and($log->subject_type)->toBe($user->getMorphClass())
        ->and($log->subject_id)->toBe((string) $user->id)
        ->and($log->ip)->not->toBeNull()
        ->and($log->created_at)->not->toBeNull();
});

it('records an anonymous failure', function () {
    $log = audit()->record('auth.login_failed', null, AuditResult::Failed, ['email' => 'inconnu@mail.tn']);

    expect($log->user_id)->toBeNull()
        ->and($log->result)->toBe(AuditResult::Failed)
        ->and($log->context)->toBe(['email' => 'inconnu@mail.tn']);
});

it('strips sensitive keys from the context', function () {
    $log = audit()->record('x', null, AuditResult::Failed, [
        'password' => 'p', 'new_password' => 'p', 'code' => 'c', 'activation_code' => 'c',
        'token' => 't', 'two_factor_secret' => 's', 'recovery_code' => 'r', 'email' => 'a@b.tn',
    ]);

    expect($log->context)->toBe(['email' => 'a@b.tn']);
});

it('blocks SQL updates at database level', function () {
    $log = audit()->record('x');

    DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'y']);
})->throws(QueryException::class, 'append-only');

it('blocks SQL deletes at database level', function () {
    $log = audit()->record('x');

    DB::table('audit_logs')->where('id', $log->id)->delete();
})->throws(QueryException::class, 'append-only');

it('blocks updates through the model', function () {
    audit()->record('x')->update(['action' => 'y']);
})->throws(LogicException::class);

it('blocks deletes through the model', function () {
    audit()->record('x')->delete();
})->throws(LogicException::class);

it('keeps the entries', function () {
    audit()->record('x');

    expect(AuditLog::count())->toBe(1);
});

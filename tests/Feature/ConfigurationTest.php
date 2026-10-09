<?php

it('uses the medlink security configuration', function () {
    expect(config('hashing.driver'))->toBe('argon2id')
        ->and((int) config('session.lifetime'))->toBe(15)
        ->and(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax')
        ->and(config('app.locale'))->toBe('fr')
        ->and(config('database.default'))->toBe('pgsql')
        ->and(config('medlink.lockout.max_attempts'))->toBe(5)
        ->and(config('medlink.session.absolute_hours'))->toBe(8);
});

it('ships database-backed sessions, queue and cache by default', function () {
    $example = file_get_contents(base_path('.env.example'));

    expect($example)->toContain('SESSION_DRIVER=database')
        ->toContain('SESSION_LIFETIME=15')
        ->toContain('QUEUE_CONNECTION=database')
        ->toContain('CACHE_STORE=database')
        ->toContain('HASH_DRIVER=argon2id');
});

it('serves the home page', fn () => $this->get('/')->assertOk());

<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

/**
 * Recette derrière un proxy inverse : l'adresse du client n'est lue dans X-Forwarded-For que si la
 * requête vient d'un proxy déclaré dans TRUSTED_PROXIES. Sinon, n'importe qui pourrait fausser l'IP
 * du journal d'audit et contourner les limites par adresse.
 */
beforeEach(fn () => Notification::fake());

function loggedIpForFailedLogin(): ?string
{
    User::factory()->create(['email' => 'amel@mail.tn']);

    test()->withServerVariables(['REMOTE_ADDR' => '172.30.0.2'])
        ->withHeader('X-Forwarded-For', '203.0.113.9')
        ->post(route('login.store'), ['email' => 'amel@mail.tn', 'password' => 'mauvais']);

    return AuditLog::where('action', 'auth.login_failed')->latest('id')->firstOrFail()->ip;
}

it('ignores X-Forwarded-For when no proxy is trusted', function () {
    config(['trustedproxy.proxies' => []]);

    expect(loggedIpForFailedLogin())->toBe('172.30.0.2');
});

it('uses the client address sent by a trusted proxy', function () {
    config(['trustedproxy.proxies' => ['172.30.0.0/16']]);

    expect(loggedIpForFailedLogin())->toBe('203.0.113.9');
});

it('trusts no proxy by default', function () {
    $_SERVER['TRUSTED_PROXIES'] = '';

    try {
        $config = require config_path('trustedproxy.php');
    } finally {
        unset($_SERVER['TRUSTED_PROXIES']);
    }

    expect($config['proxies'])->toBe([]);
});

it('reads a comma separated list of trusted proxies', function () {
    $_SERVER['TRUSTED_PROXIES'] = ' 172.30.0.0/16, 10.0.0.1 ';

    try {
        $config = require config_path('trustedproxy.php');
    } finally {
        unset($_SERVER['TRUSTED_PROXIES']);
    }

    expect($config['proxies'])->toBe(['172.30.0.0/16', '10.0.0.1']);
});

it('passes the root certificate to the PostgreSQL connection', function () {
    $_SERVER['DB_SSLROOTCERT'] = '/x/ca.pem';

    try {
        $config = require config_path('database.php');
    } finally {
        unset($_SERVER['DB_SSLROOTCERT']);
    }

    expect($config['connections']['pgsql']['sslrootcert'])->toBe('/x/ca.pem');
});

<?php

use Illuminate\Support\Facades\DB;

// Les bornes horaires sont liées sans décalage (format Y-m-d H:i:s) : la session
// PostgreSQL doit être en UTC, quel que soit le fuseau par défaut du serveur.
it('pins the PostgreSQL session time zone to UTC', function () {
    expect(config('database.connections.pgsql.timezone'))->toBe('UTC')
        ->and(DB::selectOne('show timezone')->TimeZone)->toBe('UTC');
});

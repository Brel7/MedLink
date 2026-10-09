<?php

return [
    'consent_version' => '2026-10',

    'password_uncompromised_check' => (bool) env('MEDLINK_PASSWORD_UNCOMPROMISED_CHECK', true),

    'lockout' => ['max_attempts' => 5, 'minutes' => 15, 'ip_per_minute' => 20],

    'activation' => ['code_ttl_days' => 7, 'max_attempts' => 5, 'throttle_per_15min' => 5, 'verified_ttl_minutes' => 15],

    'session' => ['absolute_hours' => 8, 'warning_seconds' => 120],

    // Les horodatages sont stockés en UTC ; l'agenda calcule et affiche en heure de Tunis.
    'agenda' => ['timezone' => 'Africa/Tunis', 'horizon_weeks' => 8, 'past_days' => 28, 'future_days' => 56],
];

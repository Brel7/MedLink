<?php

return [
    'consent_version' => '2026-10',

    'password_uncompromised_check' => (bool) env('MEDLINK_PASSWORD_UNCOMPROMISED_CHECK', true),

    'lockout' => ['max_attempts' => 5, 'minutes' => 15, 'ip_per_minute' => 20],

    'activation' => ['code_ttl_days' => 7, 'max_attempts' => 5, 'throttle_per_15min' => 5, 'verified_ttl_minutes' => 15],

    'session' => ['absolute_hours' => 8, 'warning_seconds' => 120],

    // Les horodatages sont stockés en UTC ; l'agenda calcule et affiche en heure de Tunis.
    'agenda' => ['timezone' => 'Africa/Tunis', 'horizon_weeks' => 8, 'past_days' => 28, 'future_days' => 56],

    // Règles fixées par la Direction (CDC §5.1) : RG-02 délai d'annulation, RG-03 limite, RG-04 rappel.
    'rendez_vous' => ['annulation_heures' => 24, 'max_futurs' => 5, 'delai_minimum_minutes' => 60, 'rappel_heures' => 24],
];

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
    // Dossier médical (PRA-05, PRA-06, SEC-02) : clé des fichiers distincte d'APP_KEY, rotation par clés précédentes.
    'dossier' => [
        'taille_max_ko' => 10240,
        'titre_max' => 150,
        'contenu_max' => 20000,
        'cle_fichiers' => env('MEDLINK_FILES_KEY'),
        'cles_precedentes' => array_values(array_filter(explode(',', (string) env('MEDLINK_FILES_PREVIOUS_KEYS', '')))),
        'clamav' => ['hote' => env('CLAMAV_HOST', 'clamav'), 'port' => (int) env('CLAMAV_PORT', 3310), 'delai_secondes' => 30],
    ],

    'rendez_vous' => ['annulation_heures' => 24, 'max_futurs' => 5, 'delai_minimum_minutes' => 60, 'rappel_heures' => 24],

    // Back-office (ADM-02, DSI-01) : fenêtre de ré-authentification TOTP du DSI, longueur du mot de passe temporaire.
    'administration' => ['reauth_minutes' => 5, 'mot_de_passe_temporaire' => 16],

    // Alertes (DSI-03) : valeurs initiales des seuils, modifiables ensuite par le DSI (table regles_alerte).
    'alertes' => [
        'analyse_minutes' => 5,
        'rafale_dossiers' => ['seuil' => 20, 'fenetre_minutes' => 10],
        'echecs_connexion' => ['seuil' => 10, 'fenetre_minutes' => 15],
        'connexion_inhabituelle' => ['debut' => '06:00', 'fin' => '22:00', 'historique_jours' => 90],
    ],

    // Statistiques (ADM-05, ADM-06) : un agrégat de moins de 5 patients n'est jamais exporté.
    'statistiques' => ['seuil_anonymat' => 5, 'periode_max_jours' => 366],

    // Maintenance annoncée (SEC-09).
    'maintenance' => ['preavis_heures' => 48, 'message_max' => 200],

    // Sauvegardes (SEC-11) : chiffrées avec la clé publique age ; la clé privée ne va jamais sur le serveur.
    'sauvegardes' => [
        'heure' => '02:00',
        'verification' => '06:00',
        'age_max_heures' => 26,
        'destinataire' => env('MEDLINK_BACKUP_RECIPIENT'),
        'dossier' => 'sauvegardes',
        'disque_distant' => 'sauvegardes_distantes',
    ],

    // Supervision (SEC-09) : contrôles toutes les 5 minutes, email aux DSI au changement d'état seulement.
    'supervision' => [
        'planificateur_minutes' => 5,
        'file_attente_minutes' => 15,
        'echecs_heures' => 24,
        'disque_libre_min_pct' => 10,
        'marge_verification_minutes' => 30,
    ],
];

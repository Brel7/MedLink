<?php

/*
 * Proxys inverses de confiance (en recette et en production : le WAF), lus par le middleware TrustProxies.
 * Vide par défaut : X-Forwarded-For est alors ignoré. Sans cette liste explicite, n'importe quel client pourrait
 * fausser l'adresse IP du journal d'audit et contourner les limites par adresse.
 */
return [
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),

    // Derrière un proxy qui termine le TLS (tunnel de démo, futur hébergement) : générer des liens https.
    'force_https' => (bool) env('FORCE_HTTPS', false),
];

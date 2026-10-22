<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as FrameworkTrustProxies;
use Illuminate\Http\Request;

/**
 * Proxys inverses de confiance, lus dans trustedproxy.proxies à chaque requête (le middleware du
 * framework ne lit que des valeurs figées au démarrage, inutilisables dans les tests).
 *
 * Sans cette liste, le schéma https annoncé par le proxy est ignoré : les URL signées envoyées par
 * email sont alors vérifiées en http, ne concordent plus et reçoivent 403 ; l'adresse enregistrée dans
 * le journal d'audit serait celle du proxy, et non celle du client.
 */
class TrustProxies extends FrameworkTrustProxies
{
    /**
     * En-têtes crus lorsque la requête vient d'un proxy déclaré.
     *
     * @var int
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_HOST
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO;

    /**
     * Adresses des proxys de confiance. Vide par défaut : X-Forwarded-For est alors ignoré.
     *
     * @return array<int, string>
     */
    protected function proxies(): array
    {
        return config('trustedproxy.proxies');
    }
}

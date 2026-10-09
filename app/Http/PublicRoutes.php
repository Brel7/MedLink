<?php

namespace App\Http;

/**
 * Seules routes accessibles sans authentification (SEC-01, refus par défaut).
 * Toute autre route doit porter un middleware « auth » : vérifié par RouteGuardTest.
 */
final class PublicRoutes
{
    public const NAMES = [
        'home',
        'privacy',
        'activation.show',
        'activation.verify',
        'activation.account',
        'activation.complete',
        'login',
        'login.store',
        'password.request',
        'password.email',
        'password.reset',
        'password.update',
        'two-factor.login',
        'two-factor.login.store',
    ];
}

<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Middleware\TrustHosts;

/*
 * Hôte de confiance (relecture du sous-projet 6) : derrière le WAF, Laravel croit les en-têtes X-Forwarded-Host et
 * X-Forwarded-Prefix du proxy de confiance. Sans liste d'hôtes, un client qui les forge choisirait l'hôte des liens
 * envoyés par email (réinitialisation de mot de passe). Hors local et hors tests, seul l'hôte d'APP_URL est accepté ;
 * toute autre valeur reçoit 400 (contrôle C10 de scripts/controle-recette.py, sur la recette en production).
 */

it('trusts only the host of APP_URL, without subdomains', function () {
    config(['app.url' => 'https://medlink.localhost:8443']);

    expect(app(TrustHosts::class)->hosts())->toBe(['^medlink\.localhost$']);
});

it('checks the host on every request', function () {
    expect(app(Kernel::class)->getGlobalMiddleware())->toContain(TrustHosts::class);
});

<?php

use Illuminate\Support\Facades\Route;

// Espace DSI (DSI-01 à DSI-03, SEC-09) : administration de la sécurité, sans aucun accès au contenu médical.
// Les écritures passent par la ré-authentification TOTP et le limiteur « administration ».
Route::middleware('role:dsi')->prefix('dsi')->name('dsi.')->where(['user' => '[0-9]{1,18}'])->group(function () {
    //
});

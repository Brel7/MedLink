<?php

use App\Http\Controllers\Dsi\JournalController;
use App\Http\Controllers\Dsi\ReauthentificationController;
use App\Http\Controllers\Dsi\RoleController;
use Illuminate\Support\Facades\Route;

// Espace DSI (DSI-01 à DSI-03, SEC-09) : administration de la sécurité, sans aucun accès au contenu médical.
// Les écritures passent par la ré-authentification TOTP et le limiteur « administration ».
Route::middleware('role:dsi')->prefix('dsi')->name('dsi.')->where(['user' => '[0-9]{1,18}'])->group(function () {
    Route::get('confirmer', [ReauthentificationController::class, 'show'])->name('reauth.show');
    Route::post('confirmer', [ReauthentificationController::class, 'store'])->middleware('throttle:reauth')->name('reauth.store');

    // Rôles et MFA (DSI-01) : chaque écriture exige un code TOTP de moins de 5 minutes.
    Route::middleware('permission:roles.manage')->prefix('roles')->name('roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->middleware('throttle:creneaux')->name('index');
        Route::middleware(['reauth.totp', 'throttle:administration'])->group(function () {
            Route::post('{user}', [RoleController::class, 'assign'])->name('assign');
            Route::post('{user}/retirer', [RoleController::class, 'revoke'])->name('revoke');
            Route::post('{user}/mfa', [RoleController::class, 'resetMfa'])->name('reset-mfa');
        });
    });

    // Journal d'audit (DSI-02) : lecture seule, aucune route d'écriture.
    Route::middleware('permission:audit.view')->prefix('journal')->name('journal.')->group(function () {
        Route::get('/', [JournalController::class, 'index'])->middleware('throttle:creneaux')->name('index');
    });
});

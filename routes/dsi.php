<?php

use App\Http\Controllers\Dsi\AlerteController;
use App\Http\Controllers\Dsi\EtatSystemeController;
use App\Http\Controllers\Dsi\JournalController;
use App\Http\Controllers\Dsi\MaintenanceController;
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

    // Alertes de sécurité (DSI-03) : le réglage d'une règle exige un code TOTP de moins de 5 minutes.
    Route::middleware('permission:alertes.manage')->prefix('alertes')->name('alertes.')->where(['alerte' => '[0-9]{1,18}', 'regle' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [AlerteController::class, 'index'])->middleware('throttle:creneaux')->name('index');
        Route::middleware('throttle:administration')->group(function () {
            Route::post('{alerte}/traiter', [AlerteController::class, 'resolve'])->name('resolve');
            Route::patch('regles/{regle}', [AlerteController::class, 'updateRule'])->middleware('reauth.totp')->name('rules.update');
        });
    });

    // Maintenance annoncée (SEC-09) : au moins 48 h de préavis, bandeau pour tous jusqu'à la fin.
    Route::middleware('permission:maintenance.manage')->prefix('maintenance')->name('maintenance.')->where(['maintenance' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', [MaintenanceController::class, 'index'])->middleware('throttle:creneaux')->name('index');
        Route::middleware(['reauth.totp', 'throttle:administration'])->group(function () {
            Route::post('/', [MaintenanceController::class, 'store'])->name('store');
            Route::post('{maintenance}/annuler', [MaintenanceController::class, 'cancel'])->name('cancel');
        });
    });

    // État du système (SEC-09) : lecture seule, les contrôles tournent toutes les 5 minutes sur le planificateur.
    Route::get('etat-systeme', [EtatSystemeController::class, 'index'])
        ->middleware(['permission:supervision.view', 'throttle:creneaux'])
        ->name('etat-systeme.index');
});

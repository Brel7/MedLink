<?php

use App\Http\Controllers\Administratif\CompteController;
use App\Http\Controllers\Administratif\RendezVousController;
use Illuminate\Support\Facades\Route;

// Comptes (ADM-02) : création sans rôle, désactivation sans suppression, mot de passe temporaire.
Route::middleware(['role:administratif', 'permission:comptes.manage'])
    ->prefix('administratif/comptes')
    ->name('administratif.comptes.')
    ->where(['user' => '[0-9]{1,18}'])
    ->group(function () {
        Route::get('/', [CompteController::class, 'index'])->middleware('throttle:creneaux')->name('index');
        Route::get('nouveau', [CompteController::class, 'create'])->name('create');
        Route::post('/', [CompteController::class, 'store'])->middleware('throttle:administration')->name('store');
        Route::post('{user}/desactiver', [CompteController::class, 'deactivate'])->middleware('throttle:administration')->name('deactivate');
        Route::post('{user}/reactiver', [CompteController::class, 'reactivate'])->middleware('throttle:administration')->name('reactivate');
        Route::post('{user}/mot-de-passe', [CompteController::class, 'temporaryPassword'])->middleware('throttle:administration')->name('temporary-password');
    });

// Rendez-vous pris par le standard (ADM-07) : recherche du dossier par numéro exact, sans le motif.
Route::middleware(['role:administratif', 'permission:rendez-vous.manage-any'])
    ->prefix('administratif/rendez-vous')
    ->name('administratif.rendez-vous.')
    ->group(function () {
        Route::get('/', [RendezVousController::class, 'index'])->middleware('throttle:creneaux')->name('index');
        Route::get('dossiers/{patient}/nouveau', [RendezVousController::class, 'create'])->middleware('throttle:creneaux')->name('create');
        Route::post('dossiers/{patient}', [RendezVousController::class, 'store'])->middleware('throttle:rendez-vous')->name('store');
        Route::delete('{rendezVous}', [RendezVousController::class, 'destroy'])->middleware('throttle:rendez-vous')->name('destroy');
        Route::post('{rendezVous}/deplacer', [RendezVousController::class, 'move'])->middleware('throttle:rendez-vous')->name('move');
    });

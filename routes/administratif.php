<?php

use App\Http\Controllers\Administratif\RendezVousController;
use Illuminate\Support\Facades\Route;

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

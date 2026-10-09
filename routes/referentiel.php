<?php

use App\Http\Controllers\Agenda\AgendaPraticienController;
use App\Http\Controllers\Referentiel\CliniqueController;
use App\Http\Controllers\Referentiel\FermetureController;
use App\Http\Controllers\Referentiel\PraticienController;
use App\Http\Controllers\Referentiel\SpecialiteController;
use App\Http\Controllers\Referentiel\TrajetController;
use Illuminate\Support\Facades\Route;

// Référentiel (ADM-03) : réservé au personnel administratif qui détient la permission.
Route::middleware(['role:administratif', 'permission:referentiel.manage'])
    ->prefix('administratif/referentiel')
    ->name('administratif.referentiel.')
    ->group(function () {
        Route::get('cliniques', [CliniqueController::class, 'index'])->name('cliniques.index');
        Route::get('cliniques/{clinique}/modifier', [CliniqueController::class, 'edit'])->name('cliniques.edit');
        Route::put('cliniques/{clinique}', [CliniqueController::class, 'update'])->name('cliniques.update');

        Route::post('cliniques/{clinique}/fermetures', [FermetureController::class, 'store'])->name('fermetures.store');
        Route::delete('fermetures/{fermeture}', [FermetureController::class, 'destroy'])->name('fermetures.destroy');
        Route::put('trajets/{trajet}', [TrajetController::class, 'update'])->name('trajets.update');

        Route::get('specialites', [SpecialiteController::class, 'index'])->name('specialites.index');
        Route::post('specialites', [SpecialiteController::class, 'store'])->name('specialites.store');
        Route::put('specialites/{specialite}', [SpecialiteController::class, 'update'])->name('specialites.update');

        Route::get('praticiens', [PraticienController::class, 'index'])->name('praticiens.index');
        Route::get('praticiens/{user}', [PraticienController::class, 'edit'])->name('praticiens.edit');
        Route::put('praticiens/{user}', [PraticienController::class, 'update'])->name('praticiens.update');
    });

// Agendas des praticiens en lecture seule (préparation de la saisie par le standard, sous-projet 3).
Route::get('administratif/agendas', AgendaPraticienController::class)
    ->middleware(['role:administratif', 'permission:agenda.view-any'])
    ->name('administratif.agendas.show');

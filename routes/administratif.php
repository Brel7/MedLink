<?php

use App\Http\Controllers\Administratif\CompteController;
use App\Http\Controllers\Administratif\DossierPatientController;
use App\Http\Controllers\Administratif\ExportStatistiquesController;
use App\Http\Controllers\Administratif\RendezVousController;
use App\Http\Controllers\Administratif\SupervisionController;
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
        // Recharger la page du mot de passe (adresse du POST) ramène à la liste, sans le réafficher.
        Route::get('{user}/mot-de-passe', [CompteController::class, 'reloadTemporaryPassword'])->name('temporary-password.reload');
    });

// Dossiers patients (ADM-04, RG-09) : création après contrôle de l'identité, code d'activation affiché une fois.
Route::middleware(['role:administratif', 'permission:dossiers-patients.manage'])
    ->prefix('administratif/dossiers')
    ->name('administratif.dossiers.')
    ->where(['patient' => '[0-9]{1,18}'])
    ->group(function () {
        Route::get('/', [DossierPatientController::class, 'index'])->middleware('throttle:creneaux')->name('index');
        Route::get('nouveau', [DossierPatientController::class, 'create'])->name('create');
        Route::post('/', [DossierPatientController::class, 'store'])->middleware('throttle:administration')->name('store');
        Route::get('{patient}', [DossierPatientController::class, 'show'])->middleware('throttle:creneaux')->name('show');
        Route::post('{patient}/identite', [DossierPatientController::class, 'verifyIdentity'])->middleware('throttle:administration')->name('verify-identity');
        Route::post('{patient}/code', [DossierPatientController::class, 'issueCode'])->middleware('throttle:administration')->name('issue-code');
        // Recharger la page du code (adresse du POST) ramène à la fiche, sans le réafficher.
        Route::get('{patient}/code', [DossierPatientController::class, 'reloadCode'])->name('issue-code.reload');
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

// Supervision (ADM-05, ADM-06) : indicateurs d'activité et export anonymisé, sans nom ni contenu médical.
Route::middleware(['role:administratif', 'permission:statistiques.view'])
    ->prefix('administratif/supervision')
    ->name('administratif.supervision.')
    ->group(function () {
        Route::get('/', [SupervisionController::class, 'index'])->middleware('throttle:creneaux')->name('index');
        Route::get('export', ExportStatistiquesController::class)->middleware('throttle:exports')->name('export');
    });

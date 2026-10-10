<?php

use App\Http\Controllers\Patient\CreneauController;
use App\Http\Controllers\Patient\DocumentController;
use App\Http\Controllers\Patient\RendezVousController;
use Illuminate\Support\Facades\Route;

// Espace patient : chacun ne voit et ne réserve que pour son propre dossier (PAT-04 à PAT-07).
Route::middleware(['role:patient', 'permission:rendez-vous.book-own'])->prefix('patient')->name('patient.')->group(function () {
    Route::get('rendez-vous', [RendezVousController::class, 'index'])->name('rendez-vous.index');
    Route::get('rendez-vous/nouveau', CreneauController::class)->middleware('throttle:creneaux')->name('rendez-vous.create');
    Route::post('rendez-vous', [RendezVousController::class, 'store'])->middleware('throttle:rendez-vous')->name('rendez-vous.store');
    Route::delete('rendez-vous/{rendezVous}', [RendezVousController::class, 'destroy'])->middleware('throttle:rendez-vous')->name('rendez-vous.destroy');
});

// Mes résultats (PAT-08) : seulement les documents publiés et non retirés de son propre dossier.
Route::middleware(['role:patient', 'permission:documents.view-own'])->prefix('patient')->name('patient.')
    ->where(['document' => '[0-9]{1,18}'])
    ->group(function () {
        Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
        Route::get('documents/{document}/telecharger', [DocumentController::class, 'download'])->middleware('throttle:telechargements')->name('documents.download');
    });

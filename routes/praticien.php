<?php

use App\Http\Controllers\Agenda\AbsenceController;
use App\Http\Controllers\Agenda\AgendaController;
use App\Http\Controllers\Agenda\DisponibiliteController;
use Illuminate\Support\Facades\Route;

// Espace praticien : chacun ne gère que ses propres disponibilités (PRA-03).
Route::middleware('role:praticien')->prefix('praticien')->name('praticien.')->group(function () {
    Route::get('agenda', AgendaController::class)->middleware('permission:agenda.view-own')->name('agenda');

    Route::middleware('permission:disponibilites.manage-own')->group(function () {
        Route::get('disponibilites', [DisponibiliteController::class, 'index'])->name('disponibilites.index');
        Route::post('disponibilites', [DisponibiliteController::class, 'store'])->name('disponibilites.store');
        Route::put('disponibilites/{disponibilite}', [DisponibiliteController::class, 'update'])->name('disponibilites.update');
        Route::delete('disponibilites/{disponibilite}', [DisponibiliteController::class, 'destroy'])->name('disponibilites.destroy');

        Route::post('absences', [AbsenceController::class, 'store'])->name('absences.store');
        Route::delete('absences/{absence}', [AbsenceController::class, 'destroy'])->name('absences.destroy');
    });
});

<?php

use App\Http\Controllers\Agenda\AbsenceController;
use App\Http\Controllers\Agenda\AgendaController;
use App\Http\Controllers\Agenda\DisponibiliteController;
use App\Http\Controllers\Praticien\CompteRenduController;
use App\Http\Controllers\Praticien\DocumentController;
use App\Http\Controllers\Praticien\PatientController;
use App\Http\Controllers\Praticien\RendezVousController;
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

    // Rendez-vous de son agenda (PRA-08) : la policy vérifie qu'il s'agit bien des siens.
    Route::middleware('permission:rendez-vous.manage-own')->prefix('rendez-vous/{rendezVous}')->name('rendez-vous.')->group(function () {
        Route::get('/', [RendezVousController::class, 'show'])->middleware('throttle:creneaux')->name('show');
        Route::delete('/', [RendezVousController::class, 'destroy'])->middleware('throttle:rendez-vous')->name('destroy');
        Route::post('deplacer', [RendezVousController::class, 'move'])->middleware('throttle:rendez-vous')->name('move');
        Route::post('non-honore', [RendezVousController::class, 'noShow'])->middleware('throttle:rendez-vous')->name('no-show');
    });

    // Dossier médical (PRA-04) : la policy vérifie la relation thérapeutique, chaque ouverture est journalisée.
    // Identifiants numériques seulement (18 chiffres au plus, la taille d'un bigint) : une adresse forgée donne 404, jamais 500.
    Route::middleware('permission:dossier.access-own')
        ->where(['patient' => '[0-9]{1,18}', 'compteRendu' => '[0-9]{1,18}', 'document' => '[0-9]{1,18}'])
        ->group(function () {
            Route::get('patients', [PatientController::class, 'index'])->middleware('throttle:creneaux')->name('patients.index');
            Route::get('patients/{patient}', [PatientController::class, 'show'])->middleware('throttle:creneaux')->name('patients.show');

            Route::post('patients/{patient}/comptes-rendus', [CompteRenduController::class, 'store'])->middleware('throttle:dossier')->name('comptes-rendus.store');
            Route::get('comptes-rendus/{compteRendu}', [CompteRenduController::class, 'show'])->middleware('throttle:creneaux')->name('comptes-rendus.show');
            Route::post('comptes-rendus/{compteRendu}/versions', [CompteRenduController::class, 'update'])->middleware('throttle:dossier')->name('comptes-rendus.update');

            // Documents (PRA-06) : chaque dépôt passe par le contrôle du format et l'antivirus.
            Route::post('patients/{patient}/documents', [DocumentController::class, 'store'])->middleware('throttle:documents')->name('documents.store');
            Route::post('documents/{document}/publier', [DocumentController::class, 'publish'])->middleware('throttle:dossier')->name('documents.publish');
            Route::post('documents/{document}/retirer', [DocumentController::class, 'withdraw'])->middleware('throttle:dossier')->name('documents.withdraw');
            Route::get('documents/{document}/telecharger', [DocumentController::class, 'download'])->middleware('throttle:telechargements')->name('documents.download');
        });
});

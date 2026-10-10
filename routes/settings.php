<?php

use App\Http\Controllers\Settings\EmailChangeController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

// Profil et sécurité, communs à tous les rôles. L'identité est en lecture seule :
// elle provient du dossier vérifié en clinique (correction par le personnel administratif).
Route::middleware(['auth'])->group(function () {
    Route::get('settings', fn () => to_route('profile.edit'));

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::post('settings/email', [EmailChangeController::class, 'store'])
        ->middleware([RequirePassword::class, 'throttle:6,1'])
        ->name('settings.email.request');

    Route::get('settings/email/confirm/{hash}', [EmailChangeController::class, 'confirm'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('settings.email.confirm');

    Route::put('settings/rappels', [ProfileController::class, 'updateRappels'])
        ->middleware('role:patient')
        ->name('settings.rappels.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

<?php

use App\Enums\Role;
use App\Http\Controllers\Activation\CreateAccountController;
use App\Http\Controllers\Activation\VerifyCodeController;
use App\Http\Controllers\CompteEnAttenteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Security\ForcedMfaController;
use App\Http\Controllers\Security\ForcedPasswordController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'welcome', [
    'clinics' => ['Tunis', 'Sousse', 'Sfax'],
    'specialties' => ['Médecine générale', 'Cardiologie', 'Pédiatrie'],
])->name('home');

Route::get('confidentialite', fn () => Inertia::render('legal/privacy', [
    'version' => config('medlink.consent_version'),
]))->name('privacy');

// Activation du compte patient à partir d'un dossier vérifié en clinique (PAT-01).
Route::middleware('guest')->prefix('activation')->name('activation.')->group(function () {
    Route::get('/', [VerifyCodeController::class, 'show'])->name('show');
    Route::post('/', [VerifyCodeController::class, 'store'])->middleware('throttle:activation')->name('verify');
    Route::get('compte', [CreateAccountController::class, 'show'])->name('account');
    Route::post('compte', [CreateAccountController::class, 'store'])->name('complete');
});

// Prolonge l'inactivité depuis la modale d'expiration ; ne prolonge pas la durée absolue de 8 h.
Route::post('session/ping', fn () => response()->noContent())->middleware('auth')->name('session.ping');

// Remplacement obligatoire d'un mot de passe temporaire.
Route::middleware(['auth', 'verified'])->prefix('securite')->name('security.')->group(function () {
    Route::get('mfa-obligatoire', [ForcedMfaController::class, 'show'])
        ->middleware(RequirePassword::class)
        ->name('mfa.forced');
    Route::get('mot-de-passe-obligatoire', [ForcedPasswordController::class, 'show'])->name('password.forced');
    Route::put('mot-de-passe-obligatoire', [ForcedPasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('password.forced.update');
});

// Espaces par rôle (SEC-01) : authentification, email vérifié, mot de passe définitif, puis rôle.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'redirect'])->name('dashboard');
    // Compte du personnel créé par l'administratif, en attente d'un rôle attribué par le DSI (ADM-02).
    Route::get('compte-en-attente', CompteEnAttenteController::class)->name('compte.en-attente');

    // Alertes du portail : chacun ne voit que les siennes.
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/lues', [NotificationController::class, 'read'])->name('notifications.read');

    foreach (Role::cases() as $role) {
        Route::get($role->value, [DashboardController::class, 'show'])
            ->middleware("role:{$role->value}")
            ->defaults('role', $role->value)
            ->name($role->homeRoute());
    }

    require __DIR__.'/referentiel.php';
    require __DIR__.'/praticien.php';
    require __DIR__.'/patient.php';
    require __DIR__.'/administratif.php';
    require __DIR__.'/dsi.php';
});

require __DIR__.'/settings.php';

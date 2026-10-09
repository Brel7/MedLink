<?php

use App\Http\Controllers\Activation\CreateAccountController;
use App\Http\Controllers\Activation\VerifyCodeController;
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

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

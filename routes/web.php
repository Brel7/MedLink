<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'welcome', [
    'clinics' => ['Tunis', 'Sousse', 'Sfax'],
    'specialties' => ['Médecine générale', 'Cardiologie', 'Pédiatrie'],
])->name('home');

Route::get('confidentialite', fn () => Inertia::render('legal/privacy', [
    'version' => config('medlink.consent_version'),
]))->name('privacy');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

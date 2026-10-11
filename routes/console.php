<?php

use App\Exploitation\ControlesSysteme;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels 24 h avant (PAT-09) : service Docker « scheduler » (php artisan schedule:work).
Schedule::command('rendez-vous:rappels')->everyFifteenMinutes()->withoutOverlapping(10);

// Sauvegarde chiffrée quotidienne (SEC-11), heure de Tunis ; le verrou d'une heure couvre une base volumineuse.
Schedule::command('sauvegardes:creer')
    ->dailyAt((string) config('medlink.sauvegardes.heure'))
    ->timezone((string) config('medlink.agenda.timezone'))
    ->withoutOverlapping(60);

// Vérification de la copie hors site (SEC-11) : relecture de l'empreinte, nouvel envoi si la copie manque.
Schedule::command('sauvegardes:verifier')
    ->dailyAt((string) config('medlink.sauvegardes.verification'))
    ->timezone((string) config('medlink.agenda.timezone'))
    ->withoutOverlapping(60);

// Supervision (SEC-09) : battement du planificateur chaque minute, contrôles toutes les 5 minutes.
Schedule::call(fn () => Cache::put(ControlesSysteme::BATTEMENT, now()->getTimestamp()))
    ->everyMinute()
    ->name('planificateur-battement');
Schedule::command('supervision:verifier')->everyFiveMinutes()->withoutOverlapping(10);

// Alertes de sécurité (DSI-03) : analyse du journal d'audit toutes les 5 minutes.
Schedule::command('alertes:analyser')->everyFiveMinutes()->withoutOverlapping(10);

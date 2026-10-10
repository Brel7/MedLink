<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Rappels 24 h avant (PAT-09) : service Docker « scheduler » (php artisan schedule:work).
Schedule::command('rendez-vous:rappels')->everyFifteenMinutes()->withoutOverlapping(10);

<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily sales digest (in-app notification + optional email) for stores that enabled it
Schedule::command('wepos:daily-report')->dailyAt('06:00');

// Nightly backup of the SQLite database + uploads; keeps the newest 14 automatic archives
Schedule::command('wepos:backup')->dailyAt('02:00');

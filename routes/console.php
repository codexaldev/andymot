<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily full backup (database + private/public files) and retention cleanup (R-CONT-01).
Schedule::command('codexal:backup-run')
    ->dailyAt('02:00')
    ->timezone((string) config('app.timezone', 'America/Lima'))
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('codexal:backup-clean')
    ->dailyAt('02:30')
    ->timezone((string) config('app.timezone', 'America/Lima'))
    ->withoutOverlapping()
    ->onOneServer();

// Periodic branch-isolated operational & fiscal alert evaluation (R-TECH-05).
Schedule::command('codexal:alerts-sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

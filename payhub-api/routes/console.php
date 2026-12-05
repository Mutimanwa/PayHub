<?php

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function (Command $command) {
    $command->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Purge quotidienne des jetons Sanctum et refresh tokens expirés.
app(Schedule::class)->command('sanctum:prune-expired --hours=24')->daily();

// Purge des journaux techniques (audit_logs exclus : append-only).
app(Schedule::class)->command('payhub:cleanup-logs --days=90')->dailyAt('02:30');

// Nettoyage hebdomadaire des jobs en échec anciens (> 7 jours).
app(Schedule::class)->command('queue:prune-failed --hours=168')->weekly();

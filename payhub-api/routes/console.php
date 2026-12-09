<?php

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function (Command $command) {
    $command->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$schedule = app(Schedule::class);

// Purge quotidienne des jetons Sanctum et refresh tokens expirés.
$schedule->command('sanctum:prune-expired --hours=24')->daily()->withoutOverlapping();

// M3 — Expiration des paiements non confirmés / sessions checkout / PaymentIntents échus.
$expirationGrace = (int) config('payhub.scheduler.expiration_grace_minutes', 30);
$schedule->command("payhub:expire-payments --grace={$expirationGrace}")
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// M3 — Réconciliation des paiements `processing` anciens via driver->fetchStatus() (hors tx SQL).
$reconcileOlderThan = (int) config('payhub.scheduler.reconcile_older_than_minutes', 15);
$reconcileChunk = (int) config('payhub.scheduler.reconcile_chunk_size', 50);
$schedule->command("payhub:reconcile-payments --older-than={$reconcileOlderThan} --limit={$reconcileChunk} --health")
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// M3 — Filet de sécurité : reprise des webhooks marchand/PSP et emails arrivés à maturité.
$schedule->command('payhub:retry-webhooks')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// Purge des journaux techniques api_requests / provider_logs (audit_logs exclus : append-only).
$schedule->command('payhub:cleanup-logs --days=90')
    ->dailyAt('02:30')
    ->withoutOverlapping()
    ->onOneServer();

// Nettoyage hebdomadaire des jobs en échec anciens (> 7 jours).
$schedule->command('queue:prune-failed --hours=168')->weekly();

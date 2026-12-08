<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// RF-GEO-02: sincronización diaria automatizada de clima (Formosa Capital) a las 06:00 AM.
Schedule::command('weather:fetch-daily')
    ->dailyAt('06:00')
    ->timezone((string) config('centinela.timezone', 'America/Argentina/Cordoba'))
    ->withoutOverlapping();

// RF-GEO-09: sincronización periódica de riesgo epidemiológico barrial desde el Hub FastAPI.
Schedule::command('epidemiology:sync-risk')
    ->hourly()
    ->timezone((string) config('centinela.timezone', 'America/Argentina/Cordoba'))
    ->withoutOverlapping();

// Ley N.º 25.326 (Hallazgo H-08): depuración diaria de eventos Outbox ya enviados (> 30 días).
Schedule::command('telemetry:prune-sent --days=30')
    ->dailyAt('03:30')
    ->timezone((string) config('centinela.timezone', 'America/Argentina/Cordoba'))
    ->withoutOverlapping();

<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Needs one cron entry on the server: `* * * * * php artisan schedule:run`
// (see deployment.md). System status warns when this stops running.
Schedule::call(fn () => Cache::forever('hazri:scheduler:last_run', now()->toIso8601String()))
    ->name('hazri-scheduler-heartbeat')
    ->everyFiveMinutes();

if (config('hazri.backup.schedule')) {
    Schedule::command('hazri:backup')->dailyAt(config('hazri.backup.time'))->withoutOverlapping()->onOneServer();
}

Schedule::command('auth:clear-resets')->daily();

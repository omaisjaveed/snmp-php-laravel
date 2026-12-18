<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Monitoring scheduler
|--------------------------------------------------------------------------
| The dispatcher checks every 30 seconds which enabled devices are due
| (last_polled_at + monitoring_interval_seconds <= now) and pushes one
| queue job per device. Device intervals of 30s / 1m / 5m / 10m are all
| driven by this single task.
|
| Run it with: php artisan schedule:work
| (On a cron-based server: * * * * * php artisan schedule:run — note the
| 30-second task then effectively runs once per minute.)
*/

Schedule::command('monitor:dispatch-due')
    ->everyThirtySeconds()
    ->withoutOverlapping()
    ->onOneServer();

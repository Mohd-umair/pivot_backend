<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
| Scheduled tasks. Production runs `php artisan schedule:run` every minute
| (cron on Linux, Task Scheduler on Windows); see docs/DEPLOYMENT.md.
| Times are Asia/Dubai.
*/

$timezone = (string) config('induction.timezone');

// Daily compliance digests (alert_rules decide events, days and recipient roles).
Schedule::command('alerts:daily')
    ->dailyAt((string) config('induction.alerts.daily_at', '07:00'))
    ->timezone($timezone)
    ->withoutOverlapping()
    ->onOneServer();

// Housekeeping: failed jobs older than 30 days, expired API tokens.
Schedule::command('queue:prune-failed', ['--hours' => 720])->dailyAt('03:30')->timezone($timezone);
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->dailyAt('03:40')->timezone($timezone);
Schedule::command('notifications:prune')->dailyAt('03:50')->timezone($timezone);

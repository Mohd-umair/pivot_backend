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

// ERP employee sync (config/erp.php): only when ERP_SYNC_ENABLED=true.
if (config('erp.enabled')) {
    Schedule::command('erp:sync', ['--scheduled'])
        ->cron(($m = (int) config('erp.every_minutes', 30)) < 60 ? "*/{$m} * * * *" : '0 */'.min(24, intdiv($m, 60)).' * * *')
        ->timezone($timezone)
        ->withoutOverlapping(180)
        ->onOneServer()
        ->runInBackground();
}

// Attendance punches (config/attendance.php): only when ATTENDANCE_SYNC_ENABLED=true.
if (config('attendance.enabled')) {
    Schedule::command('attendance:sync')
        ->cron(($m = (int) config('attendance.every_minutes', 60)) < 60 ? "*/{$m} * * * *" : '5 */'.min(24, intdiv($m, 60)).' * * *')
        ->timezone($timezone)
        ->withoutOverlapping(60)
        ->onOneServer()
        ->runInBackground();
}

// Housekeeping: failed jobs older than 30 days, expired API tokens.
Schedule::command('queue:prune-failed', ['--hours' => 720])->dailyAt('03:30')->timezone($timezone);
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->dailyAt('03:40')->timezone($timezone);
Schedule::command('notifications:prune')->dailyAt('03:50')->timezone($timezone);

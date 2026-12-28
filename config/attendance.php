<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Attendance (BioTime punches, read-only)
|--------------------------------------------------------------------------
| The app copies who punched on which device on which day, so it can show
| workers who punch at another site than their current project. Nothing is
| ever written to BioTime, and nobody is transferred by this.
|
| Check the connection:  php artisan biotime:check
| Update now:            php artisan attendance:sync
*/

return [
    // Scheduled update on/off. "Update now" and `php artisan attendance:sync` work either way.
    'enabled' => (bool) env('ATTENDANCE_SYNC_ENABLED', false),

    // Minutes between scheduled updates (1-1440).
    'every_minutes' => max(1, min(1440, (int) env('ATTENDANCE_SYNC_EVERY_MINUTES', 60))),

    // Company the punching employees belong to (companies.code).
    'company_code' => env('ATTENDANCE_COMPANY_CODE', 'PIVOT'),

    // Database connection in config/database.php (read-only login).
    'connection' => 'biotime',

    'table' => env('ATTENDANCE_TABLE', 'dbo.iclock_transaction'),

    // Days of punches kept in the app; the first update reads this many.
    'keep_days' => max(3, min(60, (int) env('ATTENDANCE_KEEP_DAYS', 14))),

    // Every update reads the last days again: a device that was offline sends its punches late.
    'reread_days' => 3,

    // A punch this many minutes ahead of the BioTime server's clock is ignored (the device clock is wrong).
    'future_minutes' => 10,

    // BioTime areas whose devices count from the start. An admin can change each device.
    'worker_areas' => ['Workers'],

    // Working days (in, out, hours) from the punches. Times are site time.
    'day_starts_at' => 3, // a day shift owns the punches from 03:00 to 03:00
    'night_starts_at' => 12, // a night shift from noon to noon
    'evening_hour' => 15, // a first punch from this hour on is an evening start
    'rest_minutes' => 16 * 60, // no punch for this long = they were off
    'shortest_day_minutes' => 60, // punches closer together than this are one visit, not in and out

    // Take a missing in or out from the timekeeper's record in the ERP. On when the ERP connection is set.
    'erp_times' => (bool) env('ATTENDANCE_ERP_TIMES', (string) env('ERP_DB_HOST') !== ''),
    'erp_days' => 7, // days back to look again: the ERP is filled the same day up to a few days later
    'out_differs_minutes' => 60, // an ERP out further than this from the last punch is a different out

    // Which out counts for the hours when the two are different: 'erp' or 'punch'. The other one is shown next to it.
    'out_from' => env('ATTENDANCE_OUT_FROM', 'erp') === 'punch' ? 'punch' : 'erp',

    // Raise transfer requests (and their alerts) after each update. Parked: the project comes from the ERP.
    'transfer_requests' => (bool) env('ATTENDANCE_TRANSFER_REQUESTS', false),

    // An update still "running" after this many minutes is treated as crashed.
    'stale_after_minutes' => 60,
];

<?php

declare(strict_types=1);

namespace App\Contracts\Attendance;

/** The time in and time out that timekeepers write in the ERP. Read-only. */
interface TimekeeperTimes
{
    /**
     * Lines with at least one time, from one date to another (both included).
     *
     * @return iterable<array{employee_no: string, day: string, in: string|null, out: string|null}> number in capitals, day Y-m-d, times H:i (site time)
     */
    public function between(string $from, string $to): iterable;
}

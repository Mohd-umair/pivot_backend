<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Attendance\TimekeeperTimes;
use Illuminate\Support\Facades\DB;

/**
 * dbo.Employee_Attendance_Detail in the ERP (see `php artisan erp:attendance`).
 * NOLOCK, so timekeepers never wait for this read.
 */
final class ErpTimekeeperTimes implements TimekeeperTimes
{
    public function between(string $from, string $to): iterable
    {
        $rows = DB::connection('erp')->cursor(
            'SELECT EmployeeID AS emp, CONVERT(varchar(10), [Date], 23) AS work_day,
                    CONVERT(varchar(5), CheckIn, 108) AS check_in, CONVERT(varchar(5), CheckOut, 108) AS check_out
               FROM dbo.Employee_Attendance_Detail WITH (NOLOCK)
              WHERE [Date] >= ? AND [Date] <= ? AND (CheckIn IS NOT NULL OR CheckOut IS NOT NULL)',
            [$from, $to],
        );

        foreach ($rows as $r) {
            yield [
                'employee_no' => mb_strtoupper(trim((string) $r->emp)),
                'day' => (string) $r->work_day,
                'in' => $r->check_in,
                'out' => $r->check_out,
            ];
        }
    }
}

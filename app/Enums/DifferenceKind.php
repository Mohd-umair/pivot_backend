<?php

declare(strict_types=1);

namespace App\Enums;

/** How a day in a supplier's timesheet differs from our attendance. */
enum DifferenceKind: string
{
    /** Hours in the timesheet, no attendance at the project. */
    case NoPunch = 'no_punch';

    /** Attendance at the project, no hours in the timesheet. */
    case NotInTimesheet = 'not_in_timesheet';

    /** Hours in the timesheet, but our out punch is missing. */
    case NoOut = 'no_out';

    /** More hours in the timesheet than the time between in and out. */
    case MoreHours = 'more_hours';

    public function label(): string
    {
        return match ($this) {
            self::NoPunch => 'No punch',
            self::NotInTimesheet => 'Not in the timesheet',
            self::NoOut => 'Out punch missing',
            self::MoreHours => 'More hours than the punches',
        };
    }
}

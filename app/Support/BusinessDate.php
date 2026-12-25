<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * "Today" for date rules: the calendar day in the business time zone
 * (config induction.timezone). Laravel's own `today` / `tomorrow` in a rule are
 * UTC days, which are a day behind Dubai between midnight and 4 am.
 */
final class BusinessDate
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('induction.timezone'));
    }

    /** yyyy-mm-dd, for rules such as "before_or_equal:{$today}". */
    public static function today(): string
    {
        return self::now()->toDateString();
    }
}

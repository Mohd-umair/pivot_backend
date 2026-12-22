<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Dates as the sites type them: 08.NOV.25, 05.SEPT.26, 12.11.2026, 1/8/2025,
 * 2026-02-27, or a real Excel date. Day first, as in the UAE. A date that does
 * not exist (29.FEB.26) is refused rather than moved to another day.
 */
final class RegisterDate
{
    private const array MONTHS = [
        'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
        'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12,
    ];

    /** The date, or null when the text is not a date that exists. */
    public static function parse(string $text): ?CarbonImmutable
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        // An Excel date cell arrives as its serial number (days since 1900).
        if (is_numeric($text)) {
            $serial = (float) $text;
            if ($serial < 20000 || $serial > 80000) {
                return null;
            }

            return CarbonImmutable::instance(Date::excelToDateTimeObject(floor($serial)))->startOfDay();
        }

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $text, $m) === 1) {
            return self::make((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        $parts = preg_split('/[.\/\-\s]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[2])) {
            return null;
        }
        $month = ctype_digit($parts[1]) ? (int) $parts[1] : (self::MONTHS[substr(strtolower($parts[1]), 0, 3)] ?? 0);
        $year = (int) $parts[2];
        if (strlen($parts[2]) === 2) {
            $year += 2000;
        }

        return self::make($year, $month, (int) $parts[0]);
    }

    private static function make(int $year, int $month, int $day): ?CarbonImmutable
    {
        if ($year < 2000 || $year > 2100 || ! checkdate($month, $day, $year)) {
            return null;
        }

        return CarbonImmutable::create($year, $month, $day)?->startOfDay();
    }
}

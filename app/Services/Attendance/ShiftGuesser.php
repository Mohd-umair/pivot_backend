<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\WorkShift;
use Carbon\CarbonImmutable;

/**
 * Day or night shift, from someone's recent punches. The punch machines do not
 * say "in" or "out", so 05:00 can be the start of a day or the end of a night.
 *
 * Night needs both signs:
 *  - after a long rest (a day off) the first punch is in the evening, more often than in the morning;
 *  - evening to morning (their shift) is shorter than morning to evening (their rest).
 * One forgotten morning punch gives only the first sign, so a day worker stays on day shift.
 */
final class ShiftGuesser
{
    /** @param list<CarbonImmutable> $punches oldest first, in site time */
    public function guess(array $punches): WorkShift
    {
        $rest = (int) config('attendance.rest_minutes');
        $evening = (int) config('attendance.evening_hour');
        $starts = ['morning' => 0, 'evening' => 0];
        $gaps = ['morning' => [], 'evening' => []];

        for ($i = 1, $n = count($punches); $i < $n; $i++) {
            $from = $punches[$i - 1];
            $minutes = (int) $from->diffInMinutes($punches[$i], true);
            if ($minutes >= $rest) {
                $starts[$punches[$i]->hour >= $evening ? 'evening' : 'morning']++;
            } elseif ($minutes >= 6 * 60) {
                $gaps[$from->hour >= $evening ? 'evening' : 'morning'][] = $minutes;
            }
        }

        return $starts['evening'] > $starts['morning']
            && $gaps['evening'] !== []
            && ($gaps['morning'] === [] || $this->average($gaps['evening']) < $this->average($gaps['morning']))
            ? WorkShift::Night
            : WorkShift::Day;
    }

    /** @param non-empty-list<int> $minutes */
    private function average(array $minutes): float
    {
        return array_sum($minutes) / count($minutes);
    }
}

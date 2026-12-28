<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Attendance\TimekeeperTimes;
use App\Enums\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Puts the timekeeper's times from the ERP next to the punches of a day shift:
 *
 * - A day with only one usable punch gets the other time from the ERP. The one
 *   punch keeps its place (as in or as out, whichever ERP time it is closer to).
 * - A day with both punches keeps them. When the ERP out is far from the last
 *   punch it is kept beside it; config attendance.out_from says which one counts.
 *
 * The ERP is written hours to days later, so the last days are looked at again
 * on every update. Night shifts are left alone: the ERP holds none.
 *
 * @phpstan-type Values array{erp_in_at: string|null, erp_out_at: string|null, erp_minutes: int|null, erp_other_out_at: string|null}
 */
final readonly class ErpTimeFiller
{
    private const array NOTHING = ['erp_in_at' => null, 'erp_out_at' => null, 'erp_minutes' => null, 'erp_other_out_at' => null];

    public function __construct(private TimekeeperTimes $erp) {}

    /** @return array{filled_from_erp: int, erp_out_differs: int} days, of the last days looked at */
    public function fill(int $companyId, CarbonImmutable $today): array
    {
        // A late punch can complete a day that was filled before.
        DB::table('attendance_work_days')->where('company_id', $companyId)->where('is_incomplete', false)
            ->whereNotNull('erp_minutes')->update(self::NOTHING);
        // New punches can turn a day into a night shift.
        DB::table('attendance_work_days')->where('company_id', $companyId)->where('shift', WorkShift::Night->value)
            ->where(static fn (Builder $q) => $q->whereNotNull('erp_minutes')->orWhereNotNull('erp_other_out_at'))
            ->update(self::NOTHING);

        $counts = ['filled_from_erp' => 0, 'erp_out_differs' => 0];
        $daysBack = (int) config('attendance.erp_days');
        // The ERP is read once; the work days one day at a time, to keep memory small.
        $lines = [];
        foreach ($this->erp->between($today->subDays($daysBack)->toDateString(), $today->toDateString()) as $line) {
            $lines[$line['day']][$line['employee_no']] = [$line['in'], $line['out']];
        }
        for ($back = $daysBack; $back >= 0; $back--) {
            $day = $today->subDays($back)->toDateString();
            foreach ($this->fillDay($companyId, $day, $back === 0, $lines[$day] ?? []) as $values) {
                $counts['filled_from_erp'] += $values['erp_minutes'] === null ? 0 : 1;
                $counts['erp_out_differs'] += $values['erp_other_out_at'] === null ? 0 : 1;
            }
        }

        return $counts;
    }

    /**
     * @param  array<int|string, array{string|null, string|null}>  $lines  ERP in and out by employee number
     * @return array<int|string, Values> what the ERP adds, by punch number
     */
    private function fillDay(int $companyId, string $day, bool $isToday, array $lines): array
    {
        $rows = DB::table('attendance_work_days')->where('company_id', $companyId)
            ->where('work_date', $day)->where('shift', WorkShift::Day->value)
            // Today's last punch is not the out yet, so there is nothing to compare.
            ->when($isToday, static fn (Builder $q) => $q->where('is_incomplete', true))
            ->get(['id', 'punch_no', 'in_at', 'out_at', 'is_incomplete', 'erp_in_at', 'erp_out_at', 'erp_minutes', 'erp_other_out_at'])
            ->keyBy('punch_no')->all();

        $found = [];
        foreach (array_intersect_key($rows, $lines) as $number => $row) {
            [$in, $out] = $lines[$number];
            $line = ['day' => $day, 'in' => $in, 'out' => $out];
            $values = $row->is_incomplete ? $this->times($row, $line) : $this->otherOut($row, $line);
            if ($values !== null) {
                $found[$number] = [...self::NOTHING, ...$values];
            }
        }

        DB::transaction(function () use ($rows, $found): void {
            foreach ($rows as $number => $row) {
                $new = $found[$number] ?? self::NOTHING;
                if ($new !== $this->current($row)) {
                    DB::table('attendance_work_days')->where('id', $row->id)->update([...$new, 'updated_at' => now()]);
                }
            }
        });

        return $found;
    }

    /**
     * @param  array{day: string, in: string|null, out: string|null}  $line
     * @return array{erp_other_out_at: string}|null null = the same out, or none in the ERP
     */
    private function otherOut(\stdClass $day, array $line): ?array
    {
        $out = $this->at($line['day'], $line['out']);
        if ($out === null || $day->out_at === null || $out <= CarbonImmutable::parse((string) $day->in_at, 'UTC')) {
            return null;
        }
        $apart = CarbonImmutable::parse((string) $day->out_at, 'UTC')->diffInMinutes($out, true);

        return $apart > (int) config('attendance.out_differs_minutes') ? ['erp_other_out_at' => $out->format('Y-m-d H:i:s')] : null;
    }

    /**
     * @param  array{day: string, in: string|null, out: string|null}  $line
     * @return array{erp_in_at: string|null, erp_out_at: string|null, erp_minutes: int}|null null = the ERP does not complete this day
     */
    private function times(\stdClass $day, array $line): ?array
    {
        $punch = CarbonImmutable::parse((string) $day->in_at, 'UTC');
        $in = $this->at($line['day'], $line['in']);
        $out = $this->at($line['day'], $line['out']);

        $punchIsIn = match (true) {
            $in === null => true,
            $out === null => false,
            default => $punch->diffInMinutes($in, true) <= $punch->diffInMinutes($out, true),
        };
        $missing = $punchIsIn ? $out : $in;
        if ($missing === null) {
            return null;
        }
        [$start, $end] = $punchIsIn ? [$punch, $missing] : [$missing, $punch];

        $minutes = (int) $start->diffInMinutes($end, false);
        if ($minutes < (int) config('attendance.shortest_day_minutes')) {
            return null;
        }

        return [
            'erp_in_at' => $punchIsIn ? null : $start->format('Y-m-d H:i:s'),
            'erp_out_at' => $punchIsIn ? $end->format('Y-m-d H:i:s') : null,
            'erp_minutes' => $minutes,
        ];
    }

    /** @return Values */
    private function current(\stdClass $row): array
    {
        return [
            'erp_in_at' => $row->erp_in_at === null ? null : (string) $row->erp_in_at,
            'erp_out_at' => $row->erp_out_at === null ? null : (string) $row->erp_out_at,
            'erp_minutes' => $row->erp_minutes === null ? null : (int) $row->erp_minutes,
            'erp_other_out_at' => $row->erp_other_out_at === null ? null : (string) $row->erp_other_out_at,
        ];
    }

    private function at(string $day, ?string $time): ?CarbonImmutable
    {
        return $time === null || $time === '' ? null
            : CarbonImmutable::parse("{$day} {$time}", (string) config('induction.timezone'))->utc();
    }
}

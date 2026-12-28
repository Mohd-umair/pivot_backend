<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Attendance\TimekeeperTimes;
use App\Enums\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Days with only one usable punch get the other time from the ERP. The punch
 * machines stay the main source: a day with both punches is never touched, and
 * the one punch there is keeps its place (as in or as out, whichever ERP time
 * it is closer to).
 *
 * The ERP is written hours to days later, so the last days are looked at again
 * on every update. Night shifts are left alone: the ERP holds none.
 */
final readonly class ErpTimeFiller
{
    public function __construct(private TimekeeperTimes $erp) {}

    /** @return int days that now have both times */
    public function fill(int $companyId, CarbonImmutable $today): int
    {
        // A late punch can complete a day that was filled before.
        DB::table('attendance_work_days')->where('company_id', $companyId)->where('is_incomplete', false)
            ->whereNotNull('erp_minutes')->update($this->values(null));

        $from = $today->subDays((int) config('attendance.erp_days'))->toDateString();
        /** @var array<string, \stdClass> $open */
        $open = [];
        DB::table('attendance_work_days')->where('company_id', $companyId)->where('is_incomplete', true)
            ->where('shift', WorkShift::Day->value)->where('work_date', '>=', $from)
            ->get(['id', 'punch_no', 'work_date', 'in_at', 'erp_in_at', 'erp_out_at', 'erp_minutes'])
            ->each(static function (\stdClass $d) use (&$open): void {
                $open[$d->punch_no.'|'.substr((string) $d->work_date, 0, 10)] = $d;
            });
        if ($open === []) {
            return 0;
        }

        $found = [];
        foreach ($this->erp->between($from, $today->toDateString()) as $line) {
            $key = $line['employee_no'].'|'.$line['day'];
            if (isset($open[$key]) && ($times = $this->times($open[$key], $line)) !== null) {
                $found[$key] = $times;
            }
        }

        DB::transaction(function () use ($open, $found): void {
            foreach ($open as $key => $day) {
                $new = $this->values($found[$key] ?? null);
                if ($new !== $this->values((array) $day)) {
                    DB::table('attendance_work_days')->where('id', $day->id)->update([...$new, 'updated_at' => now()]);
                }
            }
        });

        return count($found);
    }

    /**
     * @param  array{employee_no: string, day: string, in: string|null, out: string|null}  $line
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

    /**
     * @param  array<string, mixed>|null  $day
     * @return array{erp_in_at: string|null, erp_out_at: string|null, erp_minutes: int|null}
     */
    private function values(?array $day): array
    {
        return [
            'erp_in_at' => isset($day['erp_in_at']) ? (string) $day['erp_in_at'] : null,
            'erp_out_at' => isset($day['erp_out_at']) ? (string) $day['erp_out_at'] : null,
            'erp_minutes' => isset($day['erp_minutes']) ? (int) $day['erp_minutes'] : null,
        ];
    }

    private function at(string $day, ?string $time): ?CarbonImmutable
    {
        return $time === null || $time === '' ? null
            : CarbonImmutable::parse("{$day} {$time}", (string) config('induction.timezone'))->utc();
    }
}

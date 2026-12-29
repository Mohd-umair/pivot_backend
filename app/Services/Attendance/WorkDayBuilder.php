<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\WorkShift;
use App\Models\AttendanceDevice;
use App\Models\Employee;
use App\Models\Project;
use App\Models\SupplierWorker;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns punches into working days: first punch = in, last punch = out, hours =
 * the time between them. No break is taken off.
 *
 * A day shift owns the punches from 03:00 to 03:00 the next morning, a night
 * shift from noon to noon, so a night counts on the day it started.
 *
 * The project is where the machine stands. If the machine serves several
 * projects, or none is set, it is the person's own project.
 *
 * Running it again for the same days gives the same rows (and keeps their ids).
 *
 * @phpstan-type Punch array{at: CarbonImmutable, device: int}
 */
final readonly class WorkDayBuilder
{
    public function __construct(private ShiftGuesser $shifts) {}

    /**
     * @param  CarbonImmutable  $from  first working day to write (site date)
     * @param  CarbonImmutable  $today  last one
     * @return int people with at least one working day
     */
    public function build(int $companyId, CarbonImmutable $from, CarbonImmutable $today): int
    {
        $projects = AttendanceDevice::query()->withTrashed()->where('company_id', $companyId)->with('projects')->get()
            ->mapWithKeys(static fn (AttendanceDevice $d): array => [$d->id => array_values($d->projects->map(static fn (Project $p): int => $p->id)->all())])->all();
        $numbers = DB::table('attendance_punches')->where('company_id', $companyId)->distinct()->orderBy('punch_no')
            ->pluck('punch_no')->map(static fn (mixed $no): string => (string) $no);

        $people = 0;
        foreach ($numbers->chunk(500) as $chunk) {
            $people += $this->people($companyId, array_values($chunk->all()), $projects, $from, $today);
        }

        return $people;
    }

    /**
     * @param  list<string>  $numbers
     * @param  array<int, list<int>>  $projects  project ids by device
     */
    private function people(int $companyId, array $numbers, array $projects, CarbonImmutable $from, CarbonImmutable $today): int
    {
        /** @var array<string, array{id: int, project: int|null}> $employees */
        $employees = [];
        Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $companyId)
            ->whereIn('employee_no', $numbers)->get(['id', 'employee_no', 'current_project_id'])
            ->each(static function (Employee $e) use (&$employees): void {
                $employees['#'.mb_strtoupper(trim($e->employee_no))] = ['id' => $e->id, 'project' => $e->current_project_id];
            });

        /** @var array<string, array{id: int, project: int}> $suppliers */
        $suppliers = [];
        SupplierWorker::query()->where('company_id', $companyId)->whereIn('punch_no', $numbers)->get(['id', 'punch_no', 'project_id'])
            ->each(static function (SupplierWorker $w) use (&$suppliers): void {
                $suppliers['#'.$w->punch_no] = ['id' => $w->id, 'project' => $w->project_id];
            });

        /** @var array<string, list<Punch>> $punches */
        $punches = [];
        DB::table('attendance_punches')->where('company_id', $companyId)->whereIn('punch_no', $numbers)
            ->orderBy('punched_at')->orderBy('id')->get(['punch_no', 'punched_at', 'attendance_device_id'])
            ->each(function (\stdClass $p) use (&$punches): void {
                $punches['#'.$p->punch_no][] = [
                    'at' => CarbonImmutable::parse((string) $p->punched_at, 'UTC')->setTimezone($this->timezone()),
                    'device' => (int) $p->attendance_device_id,
                ];
            });

        $rows = [];
        $people = 0;
        $now = now()->format('Y-m-d H:i:s');
        foreach ($punches as $key => $list) {
            $shift = $this->shifts->guess(array_column($list, 'at'));
            $days = $this->days($list, $shift);
            $wrote = false;
            foreach ($days as $date => $day) {
                if ($date < $from->toDateString() || $date > $today->toDateString()) {
                    continue;
                }
                $employee = $employees[$key] ?? null;
                $supplier = $employee === null ? $suppliers[$key] ?? null : null;
                $rows[] = [
                    'public_id' => (string) Str::ulid(),
                    'company_id' => $companyId,
                    'punch_no' => substr($key, 1),
                    'employee_id' => $employee['id'] ?? null,
                    'supplier_worker_id' => $supplier['id'] ?? null,
                    'project_id' => $this->project($projects[$day[0]['device']] ?? [], $employee['project'] ?? $supplier['project'] ?? null),
                    'work_date' => $date,
                    'shift' => $shift->value,
                    ...$this->hours($day, CarbonImmutable::parse($date, $this->timezone())->addDay()->addHours($this->startHour($shift))),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $wrote = true;
            }
            $people += $wrote ? 1 : 0;
        }

        DB::transaction(function () use ($companyId, $numbers, $from, $today, $rows): void {
            foreach (array_chunk($rows, 500) as $chunk) {
                // Everything but the public id and created_at follows the punches.
                DB::table('attendance_work_days')->upsert($chunk, ['company_id', 'punch_no', 'work_date'], [
                    'employee_id', 'supplier_worker_id', 'project_id', 'shift', 'in_at', 'out_at', 'minutes', 'punches',
                    'in_device_id', 'out_device_id', 'is_incomplete', 'updated_at',
                ]);
            }
            $this->removeGone($companyId, $numbers, $from, $today, $rows);
        });

        return $people;
    }

    /**
     * Days that no longer have a punch, for example the extra day of someone now known to be on night shift.
     *
     * @param  list<string>  $numbers
     * @param  list<array<string, mixed>>  $rows
     */
    private function removeGone(int $companyId, array $numbers, CarbonImmutable $from, CarbonImmutable $today, array $rows): void
    {
        $keep = [];
        foreach ($rows as $r) {
            $keep["{$r['punch_no']}|{$r['work_date']}"] = true;
        }

        $gone = DB::table('attendance_work_days')->where('company_id', $companyId)->whereIn('punch_no', $numbers)
            ->whereBetween('work_date', [$from->toDateString(), $today->toDateString()])
            ->whereNull('attendance_correction_id') // a day the timekeeper entered needs no punch
            ->get(['id', 'punch_no', 'work_date'])
            ->reject(static fn (\stdClass $d): bool => isset($keep[$d->punch_no.'|'.substr((string) $d->work_date, 0, 10)]))
            ->pluck('id');
        foreach ($gone->chunk(500) as $ids) {
            DB::table('attendance_work_days')->whereIn('id', $ids)->delete();
        }
    }

    /**
     * @param  list<Punch>  $punches
     * @return array<string, non-empty-list<Punch>> by the date the shift started
     */
    private function days(array $punches, WorkShift $shift): array
    {
        $days = [];
        foreach ($punches as $p) {
            $days[$p['at']->subHours($this->startHour($shift))->toDateString()][] = $p;
        }

        return $days;
    }

    /**
     * @param  non-empty-list<Punch>  $day
     * @param  CarbonImmutable  $end  when the shift's day is over
     * @return array<string, mixed>
     */
    private function hours(array $day, CarbonImmutable $end): array
    {
        $first = $day[0];
        $last = $day[count($day) - 1];
        $minutes = (int) $first['at']->diffInMinutes($last['at'], true);
        // Several punches in a row at the gate are one visit, not an out punch.
        $complete = $minutes >= (int) config('attendance.shortest_day_minutes');

        return [
            'in_at' => $first['at']->utc()->format('Y-m-d H:i:s'),
            'out_at' => $complete ? $last['at']->utc()->format('Y-m-d H:i:s') : null,
            'minutes' => $complete ? $minutes : null,
            'punches' => count($day),
            'in_device_id' => $first['device'],
            'out_device_id' => $complete ? $last['device'] : null,
            'is_incomplete' => ! $complete && $end->isPast(),
        ];
    }

    /** @param list<int> $here projects of the machine */
    private function project(array $here, ?int $own): ?int
    {
        return match (true) {
            count($here) === 1 => $here[0],
            $here === [] || in_array($own, $here, true) => $own,
            default => null, // a shared gate of other projects: which one is not known
        };
    }

    private function startHour(WorkShift $shift): int
    {
        return (int) config($shift === WorkShift::Night ? 'attendance.night_starts_at' : 'attendance.day_starts_at');
    }

    private function timezone(): string
    {
        return (string) config('induction.timezone');
    }
}

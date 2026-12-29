<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\CorrectionKind;
use App\Enums\WorkShift;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceWorkDay;
use App\Models\ManpowerAllocation;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a timekeeper has to look at on a project and day: only the problems.
 *
 * - missing_out: labour with no usable out, not from the ERP either;
 * - no_punch: chosen by a foreman, but no punch at the project;
 * - no_foreman: labour who punched and are in nobody's team.
 *
 * Each is settled with a reason: the times by hand, was not here, or needs no
 * foreman. A person can be in two lists.
 *
 * @phpstan-type Problem array{punch_no: string, name: string, trade: string|null, supplier: string|null, problem: string, in_at: string|null, foreman: string|null, waiting_for_erp: bool, elsewhere: string|null}
 */
final readonly class AttendanceProblems
{
    public function __construct(private ForemanTeam $team, private TeamDays $days, private ClosedMonths $closed) {}

    /** @return list<Problem> */
    public function open(Project $project, string $date): array
    {
        $present = $this->team->present($project, $date);
        $team = ManpowerAllocation::query()->where('project_id', $project->id)->where('work_date', $date)
            ->with(['employee.position', 'supplierWorker.supplier', 'foreman'])->orderBy('punch_no')->get();
        $here = $present->mapWithKeys(static fn (AttendanceWorkDay $d): array => ['#'.$d->punch_no => true])->all();
        $foremen = $this->team->allocated($project->company_id, $date, array_values($present->map(static fn (AttendanceWorkDay $d): string => $d->punch_no)->all()))
            ->mapWithKeys(static fn (ManpowerAllocation $a): array => ['#'.$a->punch_no => $a->foreman->name])->all();
        $settled = [];
        foreach ($this->corrections($project, $date) as $c) {
            $settled["{$c->kind->value}#{$c->punch_no}"] = true;
        }

        $problems = [];
        foreach ($present as $d) {
            $row = [
                ...WorkerInfo::of($d->punch_no, $d->employee, $d->supplierWorker), 'in_at' => $d->countedIn()->toIso8601String(),
                'foreman' => $foremen['#'.$d->punch_no] ?? null, 'waiting_for_erp' => false, 'elsewhere' => null,
            ];
            if ($d->isMissingOut()) {
                $problems[] = [...$row, 'problem' => 'missing_out', 'waiting_for_erp' => $d->isWaitingForErp()];
            }
            if ($row['foreman'] === null && ! isset($settled[CorrectionKind::NoTeam->value.'#'.$d->punch_no])) {
                $problems[] = [...$row, 'problem' => 'no_foreman'];
            }
        }

        $away = $team->reject(static fn (ManpowerAllocation $a): bool => isset($here['#'.$a->punch_no]) || isset($settled[CorrectionKind::Absent->value.'#'.$a->punch_no]));
        $elsewhere = AttendanceWorkDay::query()->where('company_id', $project->company_id)->where('work_date', $date)
            ->whereIn('punch_no', $away->pluck('punch_no'))->with('project')->get()
            ->mapWithKeys(static fn (AttendanceWorkDay $d): array => ['#'.$d->punch_no => $d->project->code ?? 'another site'])->all();
        foreach ($away as $a) {
            $problems[] = [
                ...WorkerInfo::of($a->punch_no, $a->employee, $a->supplierWorker), 'problem' => 'no_punch', 'in_at' => null,
                'foreman' => $a->foreman->name, 'waiting_for_erp' => false, 'elsewhere' => $elsewhere['#'.$a->punch_no] ?? null,
            ];
        }

        return $problems;
    }

    /** @return Collection<int, AttendanceCorrection> settled on this day, newest first */
    public function corrections(Project $project, string $date): Collection
    {
        return AttendanceCorrection::query()->where('project_id', $project->id)->where('work_date', $date)
            ->with(['employee.position', 'supplierWorker.supplier', 'author'])->orderByDesc('id')->get();
    }

    /**
     * Settles a problem that is open now.
     *
     * @param  array{CarbonImmutable, CarbonImmutable}|null  $times  in and out (UTC), for CorrectionKind::Times
     * @return bool false = this person has no such problem on this day
     */
    public function settle(User $timekeeper, Project $project, string $date, string $punchNo, CorrectionKind $kind, ?array $times, string $reason): bool
    {
        $fits = match ($kind) {
            CorrectionKind::Times => static fn (array $p): bool => $p['problem'] === 'missing_out' || ($p['problem'] === 'no_punch' && $p['elsewhere'] === null),
            CorrectionKind::Absent => static fn (array $p): bool => $p['problem'] === 'no_punch',
            CorrectionKind::NoTeam => static fn (array $p): bool => $p['problem'] === 'no_foreman',
        };
        $found = array_filter($this->open($project, $date), static fn (array $p): bool => $p['punch_no'] === $punchNo && $fits($p));
        if ($found === []) {
            return false;
        }

        DB::transaction(function () use ($timekeeper, $project, $date, $punchNo, $kind, $times, $reason): void {
            $this->closed->check($project->id, $date);
            $day = AttendanceWorkDay::query()->where('company_id', $project->company_id)->where('punch_no', $punchNo)->where('work_date', $date)->first();
            $who = $day ?? ManpowerAllocation::query()->where('company_id', $project->company_id)->where('punch_no', $punchNo)->where('work_date', $date)->first();
            $correction = AttendanceCorrection::query()->create([
                'project_id' => $project->id, 'punch_no' => $punchNo, 'employee_id' => $who?->employee_id, 'supplier_worker_id' => $who?->supplier_worker_id,
                'work_date' => $date, 'kind' => $kind, 'in_at' => $times[0] ?? null, 'out_at' => $times[1] ?? null, 'reason' => $reason,
            ]);
            if ($times === null) {
                return;
            }
            if ($day !== null) {
                $day->forceFill(['attendance_correction_id' => $correction->id])->save();
            } else {
                // Nobody punched: a day that stands on the timekeeper's word alone.
                (new AttendanceWorkDay)->forceFill([
                    'company_id' => $project->company_id, 'punch_no' => $punchNo, 'project_id' => $project->id, 'work_date' => $date,
                    'employee_id' => $correction->employee_id, 'supplier_worker_id' => $correction->supplier_worker_id, 'shift' => WorkShift::Day,
                    'in_at' => $times[0], 'punches' => 0, 'is_incomplete' => false, 'attendance_correction_id' => $correction->id,
                ])->save();
            }
            $this->days->reopen($project->id, $punchNo, $date, $timekeeper, "The timekeeper entered the times of {$punchNo}: {$reason}");
        });

        return true;
    }

    /** Takes a correction back: the problem is open again. */
    public function undo(User $timekeeper, AttendanceCorrection $correction): void
    {
        DB::transaction(function () use ($timekeeper, $correction): void {
            $this->closed->check($correction->project_id, $correction->work_date->toDateString());
            AttendanceWorkDay::query()->where('attendance_correction_id', $correction->id)->where('punches', 0)->delete();
            AttendanceWorkDay::query()->where('attendance_correction_id', $correction->id)->update(['attendance_correction_id' => null]);
            $correction->delete();
            if ($correction->kind === CorrectionKind::Times) {
                $this->days->reopen($correction->project_id, $correction->punch_no, $correction->work_date->toDateString(), $timekeeper,
                    "The timekeeper took back the times of {$correction->punch_no}.");
            }
        });
    }
}

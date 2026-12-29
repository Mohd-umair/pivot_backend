<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\EmployeeStatus;
use App\Models\AttendanceDevice;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Scopes\ProjectScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Workers whose latest punches are at another site than their current project.
 * Read-only: it never transfers anyone.
 *
 * Only counted devices that have a project say where someone was. A day is
 * "away" when none of the devices used that day stands on the worker's current
 * project. `days` counts such days in a row at the same site, back from the
 * latest day with a punch; days without any punch are skipped, and one day
 * back on the current project ends the row. On a device shared by several
 * projects, being on any of them is not "away".
 *
 * It is worked out from the current devices, projects and employees each time,
 * so a new device project or a transfer shows at once.
 *
 * @phpstan-type Filters array{project_id: int|null, min_days: int, search: string|null}
 * @phpstan-type Row array{employee: Employee, device: AttendanceDevice, days: int, since: string, last_day: string, last_punch_at: string}
 */
final class OtherSiteReport
{
    /**
     * @param  Filters  $filters
     * @return Collection<int, Row> latest punch first
     */
    public function rows(int $companyId, array $filters): Collection
    {
        return $this->away($companyId, $filters)
            ->filter(static fn (array $r): bool => $r['days'] >= $filters['min_days'])
            ->values();
    }

    /**
     * Everyone away in the whole company, whoever is signed in (for the transfer requests).
     *
     * @return Collection<int, Row>
     */
    public function everyone(int $companyId): Collection
    {
        return $this->collect($companyId, ['project_id' => null, 'min_days' => 1, 'search' => null], everyone: true);
    }

    /**
     * Everyone away, for the totals above the list (the day filter left out).
     *
     * @param  Filters  $filters
     * @return Collection<int, Row>
     */
    public function away(int $companyId, array $filters): Collection
    {
        return $this->collect($companyId, $filters, everyone: false);
    }

    /**
     * @param  Filters  $filters
     * @return Collection<int, Row>
     */
    private function collect(int $companyId, array $filters, bool $everyone): Collection
    {
        $devices = AttendanceDevice::query()->where('company_id', $companyId)->where('is_counted', true)
            ->whereHas('projects')->with('projects')->get()->keyBy('id');
        if ($devices->isEmpty()) {
            return new Collection;
        }

        $employees = $this->candidates($companyId, $devices->modelKeys(), $filters['search'], $everyone);
        $rows = [];
        foreach ($employees->chunk(500) as $chunk) {
            $days = DB::table('attendance_days')
                ->whereIn('employee_id', $chunk->modelKeys())->whereIn('attendance_device_id', $devices->modelKeys())
                ->orderByDesc('work_date')->orderByDesc('last_punch_at')
                ->get(['employee_id', 'attendance_device_id', 'work_date', 'last_punch_at'])
                ->groupBy('employee_id');

            foreach ($chunk as $employee) {
                $row = $this->row($employee, $days->get($employee->id, new Collection), $devices);
                if ($row !== null && $this->onProject($row, $filters['project_id'])) {
                    $rows[] = $row;
                }
            }
        }

        usort($rows, static fn (array $a, array $b): int => [$b['last_punch_at'], $b['employee']->id] <=> [$a['last_punch_at'], $a['employee']->id]);

        return new Collection($rows);
    }

    /**
     * Employees whose latest day has punches, but none on their own project.
     *
     * @param  list<int>  $deviceIds
     * @return \Illuminate\Database\Eloquent\Collection<int, Employee>
     */
    private function candidates(int $companyId, array $deviceIds, ?string $search, bool $everyone): \Illuminate\Database\Eloquent\Collection
    {
        $home = 'EXISTS (SELECT 1 FROM attendance_device_project dp
                          WHERE dp.attendance_device_id = ad.attendance_device_id AND dp.project_id = e.current_project_id)';

        $ids = DB::table('attendance_days as ad')
            ->join('employees as e', 'e.id', '=', 'ad.employee_id')
            ->where('e.company_id', $companyId)
            ->whereIn('ad.attendance_device_id', $deviceIds)
            ->groupBy('ad.employee_id')
            ->havingRaw("MAX(ad.work_date) > COALESCE(MAX(CASE WHEN {$home} THEN ad.work_date END), '1000-01-01')")
            ->select('ad.employee_id');

        $search = trim((string) $search);
        $like = '%'.addcslashes($search, '%_\\').'%';

        // Employee's own scope keeps this to the workers the user may see.
        return Employee::query()->whereIn('id', $ids)
            ->when($everyone, static fn ($q) => $q->withoutGlobalScope(ProjectScope::class))
            ->where('status', '!=', EmployeeStatus::Left)
            ->when($search !== '', static fn ($q) => $q->where(static fn ($w) => $w
                ->where('employee_no', 'like', $like)->orWhere('full_name', 'like', $like)))
            ->with(['currentProject', 'position'])
            ->get();
    }

    /**
     * @param  Collection<int, \stdClass>  $punches  newest first
     * @param  \Illuminate\Database\Eloquent\Collection<int, AttendanceDevice>  $devices
     * @return Row|null
     */
    private function row(Employee $employee, Collection $punches, \Illuminate\Database\Eloquent\Collection $devices): ?array
    {
        $latest = $punches->first();
        if ($latest === null) {
            return null;
        }
        /** @var AttendanceDevice $device */
        $device = $devices->get($latest->attendance_device_id);
        $site = $device->projects->modelKeys();

        $count = 0;
        $since = null;
        foreach ($punches->groupBy(static fn (\stdClass $p): string => substr((string) $p->work_date, 0, 10)) as $day => $rows) {
            $here = $rows->flatMap(static fn (\stdClass $p): array => $devices->get($p->attendance_device_id)?->projects->modelKeys() ?? []);
            if ($here->contains($employee->current_project_id) || $here->intersect($site)->isEmpty()) {
                break;
            }
            $count++;
            $since = (string) $day;
        }

        return $since === null ? null : [
            'employee' => $employee,
            'device' => $device,
            'days' => $count,
            'since' => $since,
            'last_day' => substr((string) $latest->work_date, 0, 10),
            'last_punch_at' => (string) $latest->last_punch_at,
        ];
    }

    /**
     * The picked project: its own workers who are away, and workers of other projects punching there.
     *
     * @param  Row  $row
     */
    private function onProject(array $row, ?int $projectId): bool
    {
        return $projectId === null
            || $row['employee']->current_project_id === $projectId
            || $row['device']->projects->contains(static fn (Project $p): bool => $p->id === $projectId);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\EmployeeStatus;
use App\Models\AttendanceDevice;
use App\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Devices that may stand at another site now, although nobody changed their
 * name: most of the workers who punched there lately belong to projects the
 * device is not set to. Only a hint for the admin. It can also be a shared
 * gate, or workers whose project is out of date.
 *
 * @phpstan-type Hint array{workers: int, others: int, projects: list<Project>}
 */
final class MovedDeviceFinder
{
    /** Fewer workers than this say too little. */
    private const int MIN_WORKERS = 10;

    /** Looks at the latest days with punches, so a move shows within days. */
    private const int DAYS = 3;

    private const int MAX_PROJECTS = 5;

    /**
     * @param  Collection<int, AttendanceDevice>  $devices  with projects loaded
     * @param  Collection<int, Project>  $projects  every project of the company
     * @return array<int, Hint> by device id
     */
    public function find(Collection $devices, Collection $projects): array
    {
        $devices = $devices->filter(static fn (AttendanceDevice $d): bool => $d->is_counted && $d->projects->isNotEmpty());
        $dates = DB::table('attendance_days')->whereIn('attendance_device_id', $devices->modelKeys())
            ->distinct()->orderByDesc('work_date')->limit(self::DAYS)->pluck('work_date');
        if ($dates->isEmpty()) {
            return [];
        }

        $counts = DB::table('attendance_days as ad')->join('employees as e', 'e.id', '=', 'ad.employee_id')
            ->whereIn('ad.attendance_device_id', $devices->modelKeys())->whereIn('ad.work_date', $dates->all())
            ->whereNull('e.deleted_at')->where('e.status', '!=', EmployeeStatus::Left->value)->whereNotNull('e.current_project_id')
            ->groupBy('ad.attendance_device_id', 'e.current_project_id')
            ->selectRaw('ad.attendance_device_id AS device_id, e.current_project_id AS project_id, COUNT(DISTINCT ad.employee_id) AS workers')
            ->get()->groupBy('device_id');
        $byId = $projects->keyBy('id');

        $hints = [];
        foreach ($devices as $device) {
            $rows = $counts->get($device->id, collect());
            $total = (int) $rows->sum('workers');
            $others = $rows->whereNotIn('project_id', $device->projects->modelKeys())->sortByDesc('workers');
            $away = (int) $others->sum('workers');
            if ($total < self::MIN_WORKERS || $away * 2 <= $total) {
                continue;
            }

            // Leave out projects with only a stray worker or two.
            $names = $others->filter(static fn (\stdClass $r): bool => $r->workers * 20 >= $away)->take(self::MAX_PROJECTS)
                ->map(static fn (\stdClass $r): ?Project => $byId->get($r->project_id))->filter()->values()->all();
            if ($names !== []) {
                $hints[$device->id] = ['workers' => $total, 'others' => $away, 'projects' => $names];
            }
        }

        return $hints;
    }
}

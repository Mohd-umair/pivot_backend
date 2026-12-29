<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\ContractType;
use App\Enums\WorkShift;
use App\Models\AttendanceWorkDay;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who worked on a day, on the projects the user may see. On a gate shared by
 * several projects, a person whose project is not known is shown to all of them.
 *
 * @phpstan-type Filters array{date: string, project_id: int|null, search: string, who: string|null, show: string|null}
 */
final readonly class DailyAttendance
{
    public const string PERMISSION = 'manpower.view';

    public const array WHO = ['labour', 'staff', 'supplier', 'unknown'];

    public const array SHOW = ['night', 'incomplete', 'erp', 'out_differs'];

    public function __construct(private PermissionResolver $permissions) {}

    /**
     * @param  Filters  $filters
     * @return LengthAwarePaginator<int, AttendanceWorkDay>
     */
    public function page(User $user, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->query($user, $filters)
            ->when($filters['show'] === 'night', static fn (Builder $q) => $q->where('shift', WorkShift::Night))
            ->when($filters['show'] === 'incomplete', static fn (Builder $q) => $q->where('is_incomplete', true)->whereNull('erp_minutes'))
            ->when($filters['show'] === 'erp', static fn (Builder $q) => $q->whereNotNull('erp_minutes'))
            ->when($filters['show'] === 'out_differs', static fn (Builder $q) => $q->whereNotNull('erp_other_out_at'))
            ->with(['employee.position', 'employee.currentProject', 'project', 'supplierWorker.supplier', 'inDevice', 'outDevice'])
            ->orderByRaw('COALESCE(out_at, in_at) DESC')->orderByDesc('id') // latest punch first
            ->paginate($perPage);
    }

    /**
     * Numbers above the list; the "Show" filter is left out of them.
     *
     * @param  Filters  $filters
     * @return array{present: int, labour: int, staff: int, supplier: int, unknown: int, night: int, incomplete: int, out_differs: int}
     */
    public function totals(User $user, array $filters): array
    {
        $contract = '(SELECT e.contract_type FROM employees e WHERE e.id = attendance_work_days.employee_id)';
        $row = $this->query($user, $filters)->toBase()->selectRaw(
            "COUNT(*) AS present,
             SUM(CASE WHEN {$contract} = ? THEN 1 ELSE 0 END) AS labour,
             SUM(CASE WHEN {$contract} = ? THEN 1 ELSE 0 END) AS staff,
             COUNT(supplier_worker_id) AS supplier,
             SUM(CASE WHEN employee_id IS NULL AND supplier_worker_id IS NULL THEN 1 ELSE 0 END) AS unknown_people,
             SUM(CASE WHEN shift = ? THEN 1 ELSE 0 END) AS night,
             SUM(CASE WHEN is_incomplete AND erp_minutes IS NULL THEN 1 ELSE 0 END) AS incomplete,
             COUNT(erp_other_out_at) AS out_differs",
            [ContractType::Labour->value, ContractType::Staff->value, WorkShift::Night->value],
        )->first();

        return [
            'present' => (int) $row?->present,
            'labour' => (int) $row?->labour,
            'staff' => (int) $row?->staff,
            'supplier' => (int) $row?->supplier,
            'unknown' => (int) $row?->unknown_people,
            'night' => (int) $row?->night,
            'incomplete' => (int) $row?->incomplete,
            'out_differs' => (int) $row?->out_differs,
        ];
    }

    /** The first day there is attendance for. */
    public function firstDay(int $companyId): ?string
    {
        $day = AttendanceWorkDay::query()->where('company_id', $companyId)->min('work_date');

        return $day === null ? null : substr((string) $day, 0, 10);
    }

    /**
     * @param  Filters  $filters
     * @return Builder<AttendanceWorkDay>
     */
    private function query(User $user, array $filters): Builder
    {
        $mine = $this->permissions->for($user)->projectIdsWith(self::PERMISSION);
        $like = '%'.addcslashes($filters['search'], '%_\\').'%';

        return AttendanceWorkDay::query()
            ->where('company_id', $user->company_id)
            ->where('work_date', $filters['date'])
            ->when($mine !== null, fn (Builder $q) => $this->on($q, $mine ?? []))
            ->when($filters['project_id'] !== null, fn (Builder $q) => $this->on($q, [(int) $filters['project_id']]))
            ->when($filters['who'] === 'unknown', static fn (Builder $q) => $q->whereNull('employee_id')->whereNull('supplier_worker_id'))
            ->when($filters['who'] === 'supplier', static fn (Builder $q) => $q->whereNotNull('supplier_worker_id'))
            ->when(in_array($filters['who'], ['labour', 'staff'], true), static fn (Builder $q) => $q
                ->whereHas('employee', static fn (Builder $e) => $e->where('contract_type', $filters['who'] === 'labour' ? ContractType::Labour : ContractType::Staff)))
            ->when($filters['search'] !== '', static fn (Builder $q) => $q->where(static fn (Builder $w) => $w
                ->where('punch_no', 'like', $like)
                ->orWhereHas('employee', static fn (Builder $e) => $e->where('full_name', 'like', $like))
                ->orWhereHas('supplierWorker', static fn (Builder $s) => $s->where('name', 'like', $like))));
    }

    /**
     * @param  Builder<AttendanceWorkDay>  $query
     * @param  list<int>  $projectIds
     * @return Builder<AttendanceWorkDay>
     */
    private function on(Builder $query, array $projectIds): Builder
    {
        return $query->where(static fn (Builder $q) => $q
            ->whereIn('project_id', $projectIds)
            ->orWhere(static fn (Builder $w) => $w->whereNull('project_id')
                ->whereHas('inDevice.projects', static fn (Builder $p) => $p->whereIn('projects.id', $projectIds))));
    }
}

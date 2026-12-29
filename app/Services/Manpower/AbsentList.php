<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\ContractType;
use App\Enums\CorrectionKind;
use App\Enums\EmployeeStatus;
use App\Models\AbsentConfirmation;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceWorkDay;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Scopes\ProjectScope;
use App\Models\SupplierWorker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The absent list: labour of a project with no attendance anywhere that day.
 * Someone who worked at another project is not absent, and someone on leave is
 * counted apart. The list follows the attendance, so it is kept as it was each
 * time someone confirms it.
 *
 * @phpstan-type Absent array{punch_no: string, name: string, trade: string|null, supplier: string|null, reason: string|null}
 */
final readonly class AbsentList
{
    /** @return list<Absent> our own people first, then the suppliers' */
    public function people(Project $project, string $date): array
    {
        $reasons = AttendanceCorrection::query()->where('project_id', $project->id)->where('work_date', $date)->where('kind', CorrectionKind::Absent)
            ->get()->mapWithKeys(static fn (AttendanceCorrection $c): array => ['#'.$c->punch_no => $c->reason])->all();

        $people = [];
        foreach ($this->employees($project, $date)->where('status', EmployeeStatus::Active)->with('position')
            ->whereNotExists(self::attendance($date, 'employee_id', 'employees.id'))->orderBy('employee_no')->get() as $e) {
            $people[] = [...WorkerInfo::of($e->employee_no, $e, null), 'reason' => $reasons['#'.$e->employee_no] ?? null];
        }
        foreach (SupplierWorker::query()->where('project_id', $project->id)->where('is_active', true)->with('supplier')
            ->whereNotExists(self::attendance($date, 'supplier_worker_id', 'supplier_workers.id'))->orderBy('punch_no')->get() as $w) {
            $people[] = [...WorkerInfo::of($w->punch_no, null, $w), 'reason' => $reasons['#'.$w->punch_no] ?? null];
        }

        return $people;
    }

    /** @return array{on_leave: int, elsewhere: int, present: int} present = everyone with attendance at the project, 0 when nothing arrived from its machines */
    public function notAbsent(Project $project, string $date): array
    {
        return [
            'on_leave' => $this->employees($project, $date)->where('status', EmployeeStatus::OnLeave)
                ->whereNotExists(self::attendance($date, 'employee_id', 'employees.id'))->count(),
            'elsewhere' => AttendanceWorkDay::query()->where('company_id', $project->company_id)->where('work_date', $date)->where('project_id', '<>', $project->id)
                ->where(static fn (Builder $q) => $q
                    ->whereHas('employee', static fn (Builder $e) => $e->where('current_project_id', $project->id)->where('contract_type', ContractType::Labour))
                    ->orWhereHas('supplierWorker', static fn (Builder $w) => $w->where('project_id', $project->id)))->count(),
            'present' => AttendanceWorkDay::query()->where('company_id', $project->company_id)->where('work_date', $date)->onProjects([$project->id])->count(),
        ];
    }

    public function confirmation(Project $project, string $date): ?AbsentConfirmation
    {
        return AbsentConfirmation::query()->where('project_id', $project->id)->where('work_date', $date)->with('author')->latest('id')->first();
    }

    /**
     * Who came onto the list and who left it since it was confirmed.
     *
     * @param  list<Absent>  $people
     * @return array{added: list<string>, removed: list<string>} names
     */
    public function changes(AbsentConfirmation $confirmed, array $people): array
    {
        $then = array_column($confirmed->people, 'name', 'punch_no');
        $now = array_column($people, 'name', 'punch_no');

        return ['added' => array_values(array_diff_key($now, $then)), 'removed' => array_values(array_diff_key($then, $now))];
    }

    /** @return bool false = the list is not the one the user saw */
    public function confirm(Project $project, string $date, int $seen): bool
    {
        $people = $this->people($project, $date);
        if (count($people) !== $seen) {
            return false;
        }
        AbsentConfirmation::query()->create(['project_id' => $project->id, 'work_date' => $date, 'people' => $people]);

        return true;
    }

    /** @return Builder<Employee> labour whose project this is, and who had joined by that day */
    private function employees(Project $project, string $date): Builder
    {
        return Employee::query()->withoutGlobalScope(ProjectScope::class)->where('current_project_id', $project->id)
            ->where('contract_type', ContractType::Labour)
            ->where(static fn (Builder $q) => $q->whereNull('joining_date')->orWhereDate('joining_date', '<=', $date));
    }

    private static function attendance(string $date, string $column, string $person): \Illuminate\Database\Query\Builder
    {
        return DB::table('attendance_work_days AS d')->selectRaw('1')->where('d.work_date', $date)->whereColumn("d.{$column}", $person);
    }
}

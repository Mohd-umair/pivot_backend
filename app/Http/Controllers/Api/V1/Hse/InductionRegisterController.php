<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Enums\ComplianceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\InductionListRequest;
use App\Http\Requests\Hse\InductionSessionRequest;
use App\Http\Resources\Hse\HseRefs;
use App\Models\Employee;
use App\Models\EmployeeCompliance;
use App\Models\Project;
use App\Services\Compliance\ComplianceWindow;
use App\Services\Hse\InductionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Induction register: active workers with their latest induction and
 * refresher status (Valid / Due soon / Overdue / Missing), per project, plus
 * recording one induction session for many workers at once.
 */
final class InductionRegisterController extends Controller
{
    public function __construct(
        private readonly ComplianceWindow $window,
        private readonly InductionService $inductions,
    ) {}

    public function index(InductionListRequest $request): JsonResponse
    {
        $base = $this->filtered($request);

        $counts = [];
        foreach (ComplianceStatus::cases() as $status) {
            $q = clone $base;
            $this->window->constrain($q, 'next_refresher_due', $status);
            $counts[$status->value] = $q->count();
        }

        $status = ComplianceStatus::tryFrom((string) $request->status());
        $query = clone $base;
        if ($status !== null) {
            $this->window->constrain($query, 'next_refresher_due', $status);
        }

        $page = $query
            ->with(['employee:id,public_id,employee_no,full_name,contract_type,position_id,current_project_id', 'employee.position:id,title', 'employee.currentProject:id,public_id,code,name'])
            // Latest induction first; workers without one come last, latest joiner first.
            ->orderByRaw('CASE WHEN last_induction_on IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('last_induction_on')
            ->orderByDesc(Employee::query()->withoutGlobalScopes()->select('joining_date')->whereColumn('employees.id', 'v_employee_compliance.employee_id'))
            ->orderByDesc('employee_id')
            ->paginate($request->perPage())
            ->withQueryString();

        $today = $this->window->today();
        $days = $this->window->dueSoonDays();

        $rows = [];
        foreach ($page->getCollection() as $r) {
            $employee = $r->employee;
            if ($employee === null) {
                continue;
            }
            $rows[] = [
                'employee' => [
                    ...(HseRefs::employee($employee) ?? []),
                    'contract_type' => $employee->contract_type->value,
                    'position' => $employee->position?->title,
                ],
                'project' => HseRefs::project($employee->currentProject),
                'last_induction_on' => $r->last_induction_on?->toDateString(),
                'next_refresher_due' => $r->next_refresher_due?->toDateString(),
                'status' => $r->inductionStatus($today, $days)->value,
            ];
        }

        return response()->json([
            'data' => $rows,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'counts' => $counts,
            ],
        ]);
    }

    /** One session, many workers: every worker must be on the session's project right now. */
    public function session(InductionSessionRequest $request): JsonResponse
    {
        /** @var Project $project */
        $project = $request->project();
        $ids = $request->employeeIds();

        $employees = Employee::query()
            ->whereIn('public_id', $ids)
            ->where('current_project_id', $project->id)
            ->get();

        if ($employees->count() !== count($ids)) {
            $missing = count($ids) - $employees->count();
            throw ValidationException::withMessages([
                'employees' => $missing === 1
                    ? '1 worker is not on this project (or not visible to you). Remove them or transfer them first.'
                    : "{$missing} workers are not on this project (or not visible to you). Remove them or transfer them first.",
            ]);
        }

        $recorded = $this->inductions->recordSession($project, $request->sessionDetails(), $employees);

        return response()->json(['data' => ['recorded' => $recorded]], 201);
    }

    /** @return Builder<EmployeeCompliance> */
    private function filtered(InductionListRequest $request): Builder
    {
        $like = $request->likePattern();
        $workers = $request->workerFilter();

        $projectIds = $request->projectIds();

        return EmployeeCompliance::query()
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('current_project_id', $projectIds ?? []))
            ->when($request->project(), fn (Builder $q, Project $p) => $q->where('current_project_id', $p->id))
            ->when($like !== null, fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $e
                ->where(fn (Builder $w) => $w->where('full_name', 'like', $like)->orWhere('employee_no', 'like', $like))))
            ->when(! $workers->isEmpty(), fn (Builder $q) => $q->whereHas('employee', fn (Builder $e) => $workers->apply($e)));
    }
}

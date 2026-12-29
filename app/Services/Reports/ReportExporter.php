<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Contracts\Auth\PermissionResolver;
use App\Enums\EmployeeStatus;
use App\Enums\SensitiveAction;
use App\Exports\ComplianceExport;
use App\Exports\EmployeesExport;
use App\Models\Employee;
use App\Models\User;
use App\Queries\EmployeeListQuery;
use App\Services\Compliance\ComplianceService;
use App\Services\Compliance\ComplianceWindow;
use App\Support\Auth\ComplianceVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Excel reports. Rows are the employee list's rows (ProjectScope + the same
 * filters), narrowed to the projects where the user holds the report's
 * export permission: viewing a project does not by itself allow taking its data
 * away, and exporting does not show what the pages hide (ComplianceVisibility).
 * Every export is written to sensitive_access_logs.
 *
 * @phpstan-import-type Filters from EmployeeListQuery
 */
final readonly class ReportExporter
{
    public function __construct(
        private EmployeeListQuery $list,
        private PermissionResolver $permissions,
        private ComplianceService $compliance,
        private ComplianceWindow $window,
        private SensitiveAccessLogger $log,
    ) {}

    /** @param Filters $filters */
    public function employees(User $user, array $filters, Request $request): BinaryFileResponse
    {
        $query = $this->query($user, $filters, 'employees.list.export');
        $this->record($user, 'employees', $filters, $query, $request);

        return Excel::download(new EmployeesExport($query, $this->window, $this->visibility($user)), $this->fileName('employees'));
    }

    /** @param Filters $filters */
    public function compliance(User $user, array $filters, Request $request): BinaryFileResponse
    {
        // Compliance is tracked for active employees only.
        $query = $this->query($user, $filters, 'safety.compliance.export')->where('employees.status', EmployeeStatus::Active->value);
        $this->record($user, 'compliance', $filters, $query, $request);

        return Excel::download(new ComplianceExport($query, $this->compliance, $this->window, $this->visibility($user)), $this->fileName('compliance'));
    }

    private function visibility(User $user): ComplianceVisibility
    {
        return ComplianceVisibility::for($this->permissions->for($user));
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Employee>
     */
    public function query(User $user, array $filters, string $permission): Builder
    {
        $query = $this->list->build($filters);
        $projectIds = $this->permissions->for($user)->projectIdsWith($permission);

        return $projectIds === null ? $query : $query->whereIn('employees.current_project_id', $projectIds);
    }

    /**
     * @param  Filters  $filters
     * @param  Builder<Employee>  $query
     */
    private function record(User $user, string $report, array $filters, Builder $query, Request $request): void
    {
        $this->log->record(SensitiveAction::Export, $user, null, $request, [
            'export' => $report,
            'filters' => array_filter($filters, static fn (mixed $v): bool => $v !== null && $v !== [] && $v !== ''),
            'rows' => (clone $query)->reorder()->count(),
        ]);
    }

    private function fileName(string $report): string
    {
        return $report.'-'.$this->window->today()->format('Y-m-d').'.xlsx';
    }
}

<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\ComplianceStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeCompliance;
use App\Services\Compliance\ComplianceWindow;
use App\Support\Auth\ComplianceVisibility;
use Illuminate\Database\Eloquent\Builder;

/**
 * The number cards above the employee list. Uses the same filters as the
 * list, so the cards and the table always agree.
 *
 * Induction and ID numbers count active employees only
 * (v_employee_compliance has no row for anyone else).
 *
 * @phpstan-import-type Filters from EmployeeListQuery
 */
final readonly class EmployeeListSummary
{
    public function __construct(
        private EmployeeListQuery $list,
        private ComplianceWindow $window,
    ) {}

    /**
     * @param  Filters  $filters
     * @return array{total: int, active: int, id_missing: int|null, induction_missing: int|null, induction_overdue: int|null}
     */
    public function counts(array $filters, ComplianceVisibility $visible): array
    {
        $employees = $this->list->build($filters)->reorder();

        return [
            'total' => (clone $employees)->count(),
            'active' => (clone $employees)->where('status', EmployeeStatus::Active)->count(),
            // null = this user may not see it, so the page leaves the card out.
            'id_missing' => $this->compliance($employees, 'nearest_id_expiry', ComplianceStatus::Missing, $visible->documents),
            'induction_missing' => $this->compliance($employees, 'next_refresher_due', ComplianceStatus::Missing, $visible->inductions),
            'induction_overdue' => $this->compliance($employees, 'next_refresher_due', ComplianceStatus::Overdue, $visible->inductions),
        ];
    }

    /**
     * @param  Builder<Employee>  $employees
     * @param  list<int>|null  $projectIds  where the user may see it (null = everywhere, [] = nowhere)
     */
    private function compliance(Builder $employees, string $column, ComplianceStatus $status, ?array $projectIds): ?int
    {
        if ($projectIds === []) {
            return null;
        }
        $query = EmployeeCompliance::query()
            ->withoutGlobalScopes() // the employee query below is already limited to the user's projects
            ->whereIn('employee_id', (clone $employees)->select('employees.id'))
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('current_project_id', $projectIds ?? []));
        $this->window->constrain($query, $column, $status);

        return $query->count();
    }
}

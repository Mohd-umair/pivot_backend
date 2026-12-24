<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\ComplianceStatus;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\EmployeeCompliance;
use App\Services\Compliance\ComplianceWindow;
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
     * @return array{total: int, active: int, id_missing: int, induction_missing: int|null, induction_overdue: int|null}
     */
    public function counts(array $filters, bool $withInduction): array
    {
        $employees = $this->list->build($filters)->reorder();

        return [
            'total' => (clone $employees)->count(),
            'active' => (clone $employees)->where('status', EmployeeStatus::Active)->count(),
            'id_missing' => $this->compliance($employees, 'nearest_id_expiry', ComplianceStatus::Missing),
            // null = this user may not see inductions, so the page leaves the card out.
            'induction_missing' => $withInduction ? $this->compliance($employees, 'next_refresher_due', ComplianceStatus::Missing) : null,
            'induction_overdue' => $withInduction ? $this->compliance($employees, 'next_refresher_due', ComplianceStatus::Overdue) : null,
        ];
    }

    /** @param  Builder<Employee>  $employees */
    private function compliance(Builder $employees, string $column, ComplianceStatus $status): int
    {
        $query = EmployeeCompliance::query()
            ->withoutGlobalScopes() // the employee query below is already limited to the user's projects
            ->whereIn('employee_id', (clone $employees)->select('employees.id'));
        $this->window->constrain($query, $column, $status);

        return $query->count();
    }
}

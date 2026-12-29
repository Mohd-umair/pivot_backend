<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\ComplianceDetailSheet;
use App\Exports\Sheets\ComplianceSummarySheet;
use App\Models\Employee;
use App\Services\Compliance\ComplianceService;
use App\Services\Compliance\ComplianceWindow;
use App\Support\Auth\ComplianceVisibility;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Compliance report: a per-project summary sheet (counts of valid / due
 * soon / overdue / missing) and a detail sheet with one row per active
 * employee. Both follow the same filters and leave out what the user may not see.
 */
final readonly class ComplianceExport implements Export, WithMultipleSheets
{
    /** @param Builder<Employee> $query active employees, already filtered and limited to exportable projects */
    public function __construct(
        private Builder $query,
        private ComplianceService $compliance,
        private ComplianceWindow $window,
        private ComplianceVisibility $visible,
    ) {}

    /** @return list<object> */
    public function sheets(): array
    {
        return [
            new ComplianceSummarySheet($this->compliance->countsByProject(null, $this->query), $this->window, $this->visible),
            new ComplianceDetailSheet($this->query, $this->window, $this->visible),
        ];
    }
}

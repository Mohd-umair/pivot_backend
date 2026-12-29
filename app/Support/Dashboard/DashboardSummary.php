<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

/**
 * KPI figures for the dashboard, limited to the user's projects.
 * Counts are of active employees. A part the user may not see is null:
 * induction and certificates each need their own view permission, ID documents the
 * reveal or edit permission (DashboardAccess), each on the project it counts. The percentage is
 * also null when there is nobody to measure.
 *
 * @phpstan-type InductionCounts array{valid: int, due_soon: int, overdue: int, missing: int}
 * @phpstan-type ProjectRow array{project_public_id: string, code: string, name: string, employees: int, induction: InductionCounts|null}
 */
final readonly class DashboardSummary
{
    /**
     * @param  list<ProjectRow>  $byProject
     * @param  InductionCounts|null  $induction
     */
    public function __construct(
        public int $activeEmployees,
        public int $labour,
        public int $staff,
        public int $projects,
        public array $byProject,
        public ?array $induction = null,
        public ?float $inductionValidPercent = null,
        public ?int $certificatesExpiring = null,
        public ?int $certificatesExpired = null,
        public ?int $idsExpiring = null,
        public ?int $idsExpired = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Support\Dashboard;

/**
 * KPI figures for the dashboard, limited to the user's projects.
 * Counts are of active employees; a compliance figure is null only when
 * there is nobody to measure (no active employees).
 *
 * @phpstan-type InductionCounts array{valid: int, due_soon: int, overdue: int, missing: int}
 * @phpstan-type ProjectRow array{project_public_id: string, code: string, name: string, employees: int, induction: InductionCounts}
 */
final readonly class DashboardSummary
{
    /**
     * @param  list<ProjectRow>  $byProject
     * @param  InductionCounts  $induction
     */
    public function __construct(
        public int $activeEmployees,
        public int $labour,
        public int $staff,
        public int $projects,
        public array $byProject,
        public array $induction = ['valid' => 0, 'due_soon' => 0, 'overdue' => 0, 'missing' => 0],
        public ?float $inductionValidPercent = null,
        public int $certificatesExpiring = 0,
        public int $certificatesExpired = 0,
        public int $idsExpiring = 0,
        public int $idsExpired = 0,
    ) {}
}

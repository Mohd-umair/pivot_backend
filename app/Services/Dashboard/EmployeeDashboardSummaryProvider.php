<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Contracts\Auth\PermissionResolver;
use App\Contracts\Dashboard\DashboardSummaryProvider;
use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Services\Compliance\ComplianceService;
use App\Support\Dashboard\DashboardSummary;
use Illuminate\Database\Eloquent\Builder;

/**
 * Employee and compliance KPIs. Employee and compliance queries are already
 * limited to the user's projects by ProjectScope; the project list is
 * limited here the same way. Induction, certificate and ID figures count only
 * the projects where the user may see them (DashboardAccess), else null.
 */
final readonly class EmployeeDashboardSummaryProvider implements DashboardSummaryProvider
{
    private const array NO_INDUCTION_COUNTS = ['valid' => 0, 'due_soon' => 0, 'overdue' => 0, 'missing' => 0];

    public function __construct(
        private PermissionResolver $resolver,
        private ComplianceService $compliance,
        private DashboardAccess $access,
    ) {}

    public function summarise(User $user, ?int $projectId = null): DashboardSummary
    {
        $base = Employee::query()
            ->where('status', EmployeeStatus::Active)
            ->when($projectId !== null, fn (Builder $q) => $q->where('current_project_id', $projectId));

        /** @var array<string, int> $byContract */
        $byContract = (clone $base)
            ->selectRaw('contract_type, COUNT(*) as total')
            ->groupBy('contract_type')
            ->pluck('total', 'contract_type')
            ->map(static fn (mixed $v): int => (int) $v)
            ->all();

        $counts = $this->compliance->countsByProject($projectId);

        $inductionProjects = $this->access->inductions($user, $projectId);
        $certificateProjects = $this->access->certificates($user, $projectId);
        $idProjects = $this->access->identityDocuments($user, $projectId);
        // Key 0 (no project) is never in a list, only covered by null = all projects.
        $covers = static fn (?array $ids, int $id): bool => $ids === null || in_array($id, $ids, true);

        $visibleProjects = Project::query()
            ->accessible($this->resolver->for($user)->projectIdsWith('employees.list.view'))
            ->when($projectId !== null, fn (Builder $q) => $q->whereKey($projectId))
            ->orderBy('code')
            ->get(['id', 'public_id', 'code', 'name']);

        $byProject = array_values($visibleProjects
            ->map(static fn (Project $p): array => [
                'project_public_id' => $p->public_id,
                'code' => $p->code,
                'name' => $p->name,
                'employees' => $counts[$p->id]['total'] ?? 0,
                'induction' => $covers($inductionProjects, $p->id) ? ($counts[$p->id]['induction'] ?? self::NO_INDUCTION_COUNTS) : null,
            ])
            ->all());

        // Totals over every row the user may see (employees without a project included).
        $induction = self::NO_INDUCTION_COUNTS;
        $total = 0;
        $certSoon = $certOver = $idSoon = $idOver = 0;
        foreach ($counts as $id => $row) {
            if ($covers($inductionProjects, $id)) {
                $total += $row['total'];
                foreach ($induction as $status => $n) {
                    $induction[$status] = $n + $row['induction'][$status];
                }
            }
            if ($covers($certificateProjects, $id)) {
                $certSoon += $row['certificates_due_soon'];
                $certOver += $row['certificates_overdue'];
            }
            if ($covers($idProjects, $id)) {
                $idSoon += $row['ids_due_soon'];
                $idOver += $row['ids_overdue'];
            }
        }
        $showInductions = $inductionProjects !== [];
        $showCertificates = $certificateProjects !== [];
        $showIds = $idProjects !== [];

        $labour = $byContract[ContractType::Labour->value] ?? 0;
        $staff = $byContract[ContractType::Staff->value] ?? 0;

        return new DashboardSummary(
            activeEmployees: $labour + $staff,
            labour: $labour,
            staff: $staff,
            projects: $visibleProjects->count(),
            byProject: $byProject,
            induction: $showInductions ? $induction : null,
            // "In date" = the refresher is not overdue yet (valid or due soon).
            inductionValidPercent: ! $showInductions || $total === 0 ? null : round(($induction['valid'] + $induction['due_soon']) * 100 / $total, 1),
            certificatesExpiring: $showCertificates ? $certSoon : null,
            certificatesExpired: $showCertificates ? $certOver : null,
            idsExpiring: $showIds ? $idSoon : null,
            idsExpired: $showIds ? $idOver : null,
        );
    }
}

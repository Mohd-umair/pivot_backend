<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\ScreeningType;
use App\Http\Resources\Hse\HseRefs;
use App\Models\Employee;
use App\Models\User;
use App\Queries\MedicalWorklistQuery;
use App\Services\Compliance\ComplianceService;
use App\Services\Compliance\ComplianceWindow;
use App\Services\Ppe\PpeExpiring;

/**
 * The dashboard's "what needs doing" lists. Each list is filled only for a
 * user who holds its permission (DashboardAccess) and is null otherwise:
 *
 *  - refreshers, certificates, IDs:  ComplianceService::alerts()
 *  - screening_*:  first workers of the medical worklist, same rows and order
 *  - ppe_*:        first rows of the Expiring PPE page, same rows and order
 *
 * Screening lists hold no medical data, only who is waiting.
 *
 * @phpstan-type WorkItem array{label: string|null, date: string|null, employee: array{id: string, employee_no: string, full_name: string}|null, project: array{id: string, code: string, name: string}|null}
 * @phpstan-type WorkList array{total: int, items: list<WorkItem>}
 *
 * @phpstan-import-type AlertItem from ComplianceService
 */
final readonly class DashboardAlerts
{
    /** Workers shown per screening / PPE list; the card links to the full page. */
    private const int WORK_ITEMS = 5;

    public function __construct(
        private DashboardAccess $access,
        private ComplianceService $compliance,
        private ComplianceWindow $window,
        private MedicalWorklistQuery $worklist,
        private PpeExpiring $ppe,
    ) {}

    /** @return array<string, array{total: int, items: list<AlertItem>}|WorkList|null> */
    public function for(User $user, ?int $projectId): array
    {
        return [
            ...$this->compliance->alerts(
                $this->access->inductions($user, $projectId),
                $this->access->certificates($user, $projectId),
                $this->access->identityDocuments($user, $projectId),
            ),
            ...$this->screenings($this->access->medical($user, $projectId)),
            ...$this->expiringPpe($user, $projectId),
        ];
    }

    /**
     * @param  list<int>|null  $projectIds
     * @return array{screening_pre_employment: WorkList|null, screening_post_induction: WorkList|null}
     */
    private function screenings(?array $projectIds): array
    {
        return [
            'screening_pre_employment' => $projectIds === [] ? null : $this->waiting(ScreeningType::PreEmployment, $projectIds),
            'screening_post_induction' => $projectIds === [] ? null : $this->waiting(ScreeningType::PostInduction, $projectIds),
        ];
    }

    /**
     * @param  list<int>|null  $projectIds
     * @return WorkList
     */
    private function waiting(ScreeningType $type, ?array $projectIds): array
    {
        $pending = $this->worklist->pending($type, $projectIds, null);
        $total = (clone $pending)->count();
        $rows = $this->worklist->sorted($type, $pending)
            ->with('currentProject:id,public_id,code,name')
            ->limit(self::WORK_ITEMS)
            ->get();

        return [
            'total' => $total,
            'items' => array_values($rows->map(static function (Employee $e) use ($type): array {
                $inducted = $e->getAttribute('inductions_max_conducted_on');

                return [
                    'label' => null,
                    // When they joined, or when they were last inducted.
                    'date' => $type === ScreeningType::PreEmployment
                        ? $e->joining_date?->toDateString()
                        : (is_string($inducted) ? substr($inducted, 0, 10) : null),
                    'employee' => HseRefs::employee($e),
                    'project' => HseRefs::project($e->currentProject),
                ];
            })->all()),
        ];
    }

    /** @return array{ppe_expired: WorkList|null, ppe_due_soon: WorkList|null} */
    private function expiringPpe(User $user, ?int $projectId): array
    {
        if ($this->access->ppe($user, $projectId) === []) {
            return ['ppe_expired' => null, 'ppe_due_soon' => null];
        }

        $totals = $this->ppe->totals($user, 'ppe.reports.view', ['project_id' => $projectId], $this->window->today());

        return [
            'ppe_expired' => $this->ppeList($user, $projectId, PpeExpiring::EXPIRED, $totals['expired']),
            'ppe_due_soon' => $this->ppeList($user, $projectId, PpeExpiring::DUE_SOON, $totals['due_soon']),
        ];
    }

    /** @return WorkList */
    private function ppeList(User $user, ?int $projectId, string $status, int $total): array
    {
        $rows = $this->ppe
            ->query($user, 'ppe.reports.view', ['project_id' => $projectId, 'status' => $status], $this->window->today())
            ->limit(self::WORK_ITEMS)
            ->get();

        $items = [];
        foreach ($rows as $line) {
            $employee = $line->issue?->employee;
            $items[] = [
                'label' => HseRefs::lookup($line->item)['name'] ?? null,
                'date' => $line->expires_on?->toDateString(),
                'employee' => HseRefs::employee($employee),
                'project' => HseRefs::project($employee?->currentProject),
            ];
        }

        return ['total' => $total, 'items' => $items];
    }
}

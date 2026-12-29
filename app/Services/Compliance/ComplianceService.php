<?php

declare(strict_types=1);

namespace App\Services\Compliance;

use App\Enums\ComplianceStatus;
use App\Enums\EmployeeStatus;
use App\Http\Resources\Hse\HseRefs;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeCompliance;
use App\Models\EmployeeIdentityDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Valid / Due soon / Overdue / Missing for inductions, certificates and IDs,
 * read from v_employee_compliance (one row per active employee) and from the
 * certificate / document tables with the same "latest record per type" rule
 * as the view. Every query here is limited to the user's projects by
 * ProjectScope (on the view and on Employee).
 *
 * @phpstan-type StatusCounts array{valid: int, due_soon: int, overdue: int, missing: int}
 * @phpstan-type ProjectCounts array{total: int, induction: StatusCounts, certificates_due_soon: int, certificates_overdue: int, ids_due_soon: int, ids_overdue: int}
 * @phpstan-type AlertItem array{kind: string, label: string, due_on: string|null, status: string, employee: array{id: string, employee_no: string, full_name: string}|null}
 */
final readonly class ComplianceService
{
    public function __construct(private ComplianceWindow $window) {}

    /**
     * Counts per current project (key 0 = no project), in one query on the view.
     * $employees narrows the count to the rows of a filtered employee query
     * (the compliance export's summary sheet).
     *
     * @param  Builder<Employee>|null  $employees
     * @return array<int, ProjectCounts>
     */
    public function countsByProject(?int $projectId = null, ?Builder $employees = null): array
    {
        [$today, $afterSoon] = $this->window->bounds();

        // Same half-open boundaries as ComplianceWindow::constrain().
        $rows = EmployeeCompliance::query()
            ->when($projectId !== null, fn (Builder $q) => $q->where('current_project_id', $projectId))
            ->when($employees, fn (Builder $q, Builder $filtered) => $q->whereIn('employee_id', (clone $filtered)->reorder()->select('employees.id')))
            ->selectRaw(<<<'SQL'
                current_project_id,
                COUNT(*) AS total,
                SUM(CASE WHEN next_refresher_due IS NULL THEN 1 ELSE 0 END) AS ind_missing,
                SUM(CASE WHEN next_refresher_due < ? THEN 1 ELSE 0 END) AS ind_overdue,
                SUM(CASE WHEN next_refresher_due >= ? AND next_refresher_due < ? THEN 1 ELSE 0 END) AS ind_due_soon,
                SUM(CASE WHEN next_refresher_due >= ? THEN 1 ELSE 0 END) AS ind_valid,
                SUM(CASE WHEN nearest_certificate_expiry < ? THEN 1 ELSE 0 END) AS cert_overdue,
                SUM(CASE WHEN nearest_certificate_expiry >= ? AND nearest_certificate_expiry < ? THEN 1 ELSE 0 END) AS cert_due_soon,
                SUM(CASE WHEN nearest_id_expiry < ? THEN 1 ELSE 0 END) AS id_overdue,
                SUM(CASE WHEN nearest_id_expiry >= ? AND nearest_id_expiry < ? THEN 1 ELSE 0 END) AS id_due_soon
                SQL, [$today, $today, $afterSoon, $afterSoon, $today, $today, $afterSoon, $today, $today, $afterSoon])
            ->groupBy('current_project_id')
            ->toBase()
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $r = (array) $row;
            $int = static fn (string $k): int => (int) ($r[$k] ?? 0);
            $out[(int) ($r['current_project_id'] ?? 0)] = [
                'total' => $int('total'),
                'induction' => [
                    'valid' => $int('ind_valid'),
                    'due_soon' => $int('ind_due_soon'),
                    'overdue' => $int('ind_overdue'),
                    'missing' => $int('ind_missing'),
                ],
                'certificates_due_soon' => $int('cert_due_soon'),
                'certificates_overdue' => $int('cert_overdue'),
                'ids_due_soon' => $int('id_due_soon'),
                'ids_overdue' => $int('id_overdue'),
            ];
        }

        return $out;
    }

    /**
     * "Needs action" lists for the dashboard: the most urgent items first,
     * with the total behind each list. Each group of lists covers the projects
     * where the user may see it: null = all projects, [] = none, so its lists
     * are null (DashboardAccess decides).
     *
     * @param  list<int>|null  $inductionProjects  refreshers
     * @param  list<int>|null  $certificateProjects
     * @param  list<int>|null  $idProjects  ID documents
     * @return array<string, array{total: int, items: list<AlertItem>}|null>
     */
    public function alerts(?array $inductionProjects, ?array $certificateProjects, ?array $idProjects, int $limit = 8): array
    {
        return [
            'refresher_overdue' => $inductionProjects === [] ? null : $this->refresherAlerts(ComplianceStatus::Overdue, $inductionProjects, $limit),
            'refresher_due_soon' => $inductionProjects === [] ? null : $this->refresherAlerts(ComplianceStatus::DueSoon, $inductionProjects, $limit),
            'certificates' => $certificateProjects === [] ? null : $this->certificateAlerts($certificateProjects, $limit),
            'ids' => $idProjects === [] ? null : $this->idAlerts($idProjects, $limit),
        ];
    }

    /**
     * Only the newest certificate of each type per worker counts: an expired
     * Rigger card replaced by a new one is no longer an alert.
     *
     * @param  Builder<EmployeeCertificate>  $query
     * @return Builder<EmployeeCertificate>
     */
    public static function latestCertificates(Builder $query): Builder
    {
        return $query->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
            ->from('employee_certificates as c2')
            ->whereColumn('c2.employee_id', 'employee_certificates.employee_id')
            ->whereColumn('c2.certificate_type_id', 'employee_certificates.certificate_type_id')
            ->whereNull('c2.deleted_at')
            ->whereColumn('c2.id', '<>', 'employee_certificates.id')
            // c2 supersedes this row when it expires later, never expires while this one does,
            // or ties with it (both open-ended or the same date) but was added later.
            ->where(fn (QueryBuilder $w) => $w
                ->whereColumn('c2.expires_on', '>', 'employee_certificates.expires_on')
                ->orWhere(fn (QueryBuilder $n) => $n->whereNull('c2.expires_on')->whereNotNull('employee_certificates.expires_on'))
                ->orWhere(fn (QueryBuilder $n) => $n->whereNull('c2.expires_on')->whereNull('employee_certificates.expires_on')->whereColumn('c2.id', '>', 'employee_certificates.id'))
                ->orWhere(fn (QueryBuilder $n) => $n->whereColumn('c2.expires_on', '=', 'employee_certificates.expires_on')->whereColumn('c2.id', '>', 'employee_certificates.id'))));
    }

    /**
     * @param  list<int>|null  $projectIds
     * @return array{total: int, items: list<AlertItem>}
     */
    private function refresherAlerts(ComplianceStatus $status, ?array $projectIds, int $limit): array
    {
        $query = EmployeeCompliance::query()
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('current_project_id', $projectIds ?? []));
        $this->window->constrain($query, 'next_refresher_due', $status);

        $rows = (clone $query)->with('employee:id,public_id,employee_no,full_name')
            ->orderBy('next_refresher_due')->orderBy('employee_id')->limit($limit)->get();

        return [
            'total' => $query->count(),
            'items' => array_values($rows->filter(fn (EmployeeCompliance $r) => $r->employee !== null)
                ->map(fn (EmployeeCompliance $r): array => $this->item(
                    'refresher',
                    'Induction refresher',
                    $r->next_refresher_due?->toDateString(),
                    $status,
                    $r->employee,
                ))->all()),
        ];
    }

    /**
     * @param  list<int>|null  $projectIds
     * @return array{total: int, items: list<AlertItem>}
     */
    private function certificateAlerts(?array $projectIds, int $limit): array
    {
        [, $afterSoon] = $this->window->bounds();
        $query = self::latestCertificates(EmployeeCertificate::query())
            ->whereNotNull('expires_on')
            ->where('expires_on', '<', $afterSoon)
            ->whereHas('employee', fn (Builder $q) => $this->activeOn($q, $projectIds));

        $rows = (clone $query)->with(['employee:id,public_id,employee_no,full_name', 'certificateType:id,name'])
            ->orderBy('expires_on')->orderBy('id')->limit($limit)->get();

        return [
            'total' => $query->count(),
            'items' => array_values($rows->map(fn (EmployeeCertificate $c): array => $this->item(
                'certificate',
                $c->certificateType->name,
                $c->expires_on?->toDateString(),
                $this->window->status($c->expires_on?->toImmutable()),
                $c->employee,
            ))->all()),
        ];
    }

    /**
     * @param  list<int>|null  $projectIds
     * @return array{total: int, items: list<AlertItem>}
     */
    private function idAlerts(?array $projectIds, int $limit): array
    {
        [, $afterSoon] = $this->window->bounds();
        $query = EmployeeIdentityDocument::query()
            ->whereNotNull('expiry_date')
            ->where('expiry_date', '<', $afterSoon)
            ->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                ->from('employee_identity_documents as d2')
                ->whereColumn('d2.employee_id', 'employee_identity_documents.employee_id')
                ->whereColumn('d2.doc_type', 'employee_identity_documents.doc_type')
                ->whereNull('d2.deleted_at')
                ->where(fn (QueryBuilder $w) => $w
                    ->whereNull('d2.expiry_date')
                    ->orWhereColumn('d2.expiry_date', '>', 'employee_identity_documents.expiry_date')))
            ->whereHas('employee', fn (Builder $q) => $this->activeOn($q, $projectIds));

        $rows = (clone $query)->with('employee:id,public_id,employee_no,full_name')
            ->orderBy('expiry_date')->orderBy('id')->limit($limit)->get(['id', 'employee_id', 'doc_type', 'expiry_date']);

        return [
            'total' => $query->count(),
            'items' => array_values($rows->map(fn (EmployeeIdentityDocument $d): array => $this->item(
                'id',
                $d->doc_type->label(),
                $d->expiry_date?->toDateString(),
                $this->window->status($d->expiry_date?->toImmutable()),
                $d->employee,
            ))->all()),
        ];
    }

    /**
     * @param  Builder<Employee>  $query
     * @param  list<int>|null  $projectIds
     */
    private function activeOn(Builder $query, ?array $projectIds): void
    {
        $query->where('status', EmployeeStatus::Active)
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('current_project_id', $projectIds ?? []));
    }

    /** @return AlertItem */
    private function item(string $kind, string $label, ?string $dueOn, ComplianceStatus $status, ?Employee $employee): array
    {
        return [
            'kind' => $kind,
            'label' => $label,
            'due_on' => $dueOn,
            'status' => $status->value,
            'employee' => HseRefs::employee($employee),

        ];
    }
}

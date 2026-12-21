<?php

declare(strict_types=1);

namespace App\Services\Alerts;

use App\Enums\AlertEvent;
use App\Enums\EmployeeStatus;
use App\Enums\IdentityDocumentType;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeCompliance;
use App\Models\EmployeeIdentityDocument;
use App\Models\PpeIssueItem;
use App\Models\Scopes\ProjectScope;
use App\Services\Compliance\ComplianceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The rows an alert rule talks about, for one company, across all projects
 * (the caller splits them per project). Reads the whole company on purpose:
 * WHO may see WHICH project is decided by the recipients' role assignments,
 * not by a signed-in user, so ProjectScope is switched off here.
 *
 *  - refresher_due:      next refresher due today .. today + days_before
 *  - refresher_overdue:  next refresher due before today
 *  - certificate_expiry: latest certificate per type expiring by today + days_before (expired included)
 *  - id_expiry:          latest ID per type expiring by today + days_before (expired included)
 *  - ppe_expiry:         latest PPE line per item a worker holds (not returned, item active)
 *                        expiring by today + days_before (expired included). Subcontractor
 *                        workers are not employees, so their PPE never shows here.
 *
 * Only active employees; ID numbers are never read (no decryption).
 *
 * @phpstan-type FoundItem array{project_id: int|null, employee_no: string, full_name: string, public_id: string, label: string, due_on: string, overdue: bool}
 */
final readonly class AlertItemFinder
{
    /** @return list<FoundItem> ordered by due date */
    public function find(int $companyId, AlertEvent $event, int $daysBefore, CarbonImmutable $today): array
    {
        $from = $today->toDateString();
        $until = $today->addDays($daysBefore + 1)->toDateString(); // exclusive

        $rows = match ($event) {
            AlertEvent::RefresherDue => $this->refreshers($companyId)
                ->where('c.next_refresher_due', '>=', $from)->where('c.next_refresher_due', '<', $until)->get(),
            AlertEvent::RefresherOverdue => $this->refreshers($companyId)
                ->where('c.next_refresher_due', '<', $from)->get(),
            AlertEvent::CertificateExpiry => $this->certificates($companyId, $until)->get(),
            AlertEvent::IdExpiry => $this->identityDocuments($companyId, $until)->get(),
            AlertEvent::PpeExpiry => $this->ppe($companyId, $until)->get(),
        };

        $items = [];
        foreach ($rows as $row) {
            $r = (array) $row;
            $due = substr((string) $r['due_on'], 0, 10);
            $label = (string) $r['label'];
            if ($event === AlertEvent::IdExpiry) {
                $label = IdentityDocumentType::tryFrom($label)?->label() ?? $label;
            }
            $items[] = [
                'project_id' => $r['project_id'] === null ? null : (int) $r['project_id'],
                'employee_no' => (string) $r['employee_no'],
                'full_name' => (string) $r['full_name'],
                'public_id' => (string) $r['public_id'],
                'label' => $label,
                'due_on' => $due,
                'overdue' => $due < $from,
            ];
        }

        return $items;
    }

    private function refreshers(int $companyId): QueryBuilder
    {
        return $this->withEmployee(
            EmployeeCompliance::query()->withoutGlobalScope(ProjectScope::class)->from('v_employee_compliance as c')->toBase(),
            'c.employee_id',
            $companyId,
        )
            ->selectRaw("c.next_refresher_due AS due_on, 'Induction refresher' AS label")
            ->orderBy('c.next_refresher_due')->orderBy('e.employee_no');
    }

    private function certificates(int $companyId, string $until): QueryBuilder
    {
        $query = ComplianceService::latestCertificates(EmployeeCertificate::query())
            ->whereNotNull('employee_certificates.expires_on')
            ->where('employee_certificates.expires_on', '<', $until)
            ->toBase()
            ->join('certificate_types as t', 't.id', '=', 'employee_certificates.certificate_type_id');

        return $this->withEmployee($query, 'employee_certificates.employee_id', $companyId)
            ->selectRaw('employee_certificates.expires_on AS due_on, t.name AS label')
            ->orderBy('employee_certificates.expires_on')->orderBy('e.employee_no');
    }

    private function identityDocuments(int $companyId, string $until): QueryBuilder
    {
        // Same "latest per type" rule as the dashboard: a renewed passport hides the old one.
        $query = EmployeeIdentityDocument::query()
            ->whereNotNull('employee_identity_documents.expiry_date')
            ->where('employee_identity_documents.expiry_date', '<', $until)
            ->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                ->from('employee_identity_documents as d2')
                ->whereColumn('d2.employee_id', 'employee_identity_documents.employee_id')
                ->whereColumn('d2.doc_type', 'employee_identity_documents.doc_type')
                ->whereNull('d2.deleted_at')
                ->where(fn (QueryBuilder $w) => $w
                    ->whereNull('d2.expiry_date')
                    ->orWhereColumn('d2.expiry_date', '>', 'employee_identity_documents.expiry_date')))
            ->toBase();

        return $this->withEmployee($query, 'employee_identity_documents.employee_id', $companyId)
            ->selectRaw('employee_identity_documents.expiry_date AS due_on, employee_identity_documents.doc_type AS label')
            ->orderBy('employee_identity_documents.expiry_date')->orderBy('e.employee_no');
    }

    private function ppe(int $companyId, string $until): QueryBuilder
    {
        // Same "latest line per item" rule as the worker's PPE status: a newer
        // issue of the item (not returned) hides the older one.
        $query = PpeIssueItem::query()
            ->whereNull('ppe_issue_items.returned_on')
            ->whereNotNull('ppe_issue_items.expires_on')
            ->where('ppe_issue_items.expires_on', '<', $until)
            ->toBase()
            ->join('ppe_issues as i', 'i.id', '=', 'ppe_issue_items.ppe_issue_id')
            ->join('ppe_items as t', 't.id', '=', 'ppe_issue_items.ppe_item_id')
            ->whereNull('i.deleted_at')
            ->whereNull('t.deleted_at')
            ->where('t.is_active', true)
            ->whereNotExists(fn (QueryBuilder $q) => $q->selectRaw('1')
                ->from('ppe_issue_items as l2')
                ->join('ppe_issues as i2', 'i2.id', '=', 'l2.ppe_issue_id')
                ->whereColumn('i2.employee_id', 'i.employee_id')
                ->whereColumn('l2.ppe_item_id', 'ppe_issue_items.ppe_item_id')
                ->whereNull('i2.deleted_at')
                ->whereNull('l2.deleted_at')
                ->whereNull('l2.returned_on')
                ->where(fn (QueryBuilder $w) => $w
                    ->whereColumn('i2.issued_on', '>', 'i.issued_on')
                    ->orWhere(fn (QueryBuilder $s) => $s->whereColumn('i2.issued_on', '=', 'i.issued_on')->whereColumn('i2.id', '>', 'i.id'))
                    ->orWhere(fn (QueryBuilder $s) => $s->whereColumn('i2.id', '=', 'i.id')->whereColumn('l2.id', '>', 'ppe_issue_items.id'))));

        return $this->withEmployee($query, 'i.employee_id', $companyId)
            ->selectRaw('ppe_issue_items.expires_on AS due_on, t.name AS label')
            ->orderBy('ppe_issue_items.expires_on')->orderBy('e.employee_no')->orderBy('t.name');
    }

    private function withEmployee(QueryBuilder $query, string $employeeColumn, int $companyId): QueryBuilder
    {
        return $query
            ->join('employees as e', 'e.id', '=', $employeeColumn)
            ->whereNull('e.deleted_at')
            ->where('e.company_id', $companyId)
            ->where('e.status', EmployeeStatus::Active->value)
            ->addSelect(['e.current_project_id as project_id', 'e.employee_no', 'e.full_name', 'e.public_id']);
    }
}

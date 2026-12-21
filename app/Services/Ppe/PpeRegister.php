<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Employee;
use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The PPE register: one row per item given (a line of an issue), newest first,
 * like the sites' "Site PPE Register Summary" (PR-029-01-F02).
 *
 * Rows are limited to issues on projects where the user holds ppe.view or
 * hse.view, and to workers the user may see (ProjectScope: employees.view).
 *
 * @phpstan-type RegisterFilters array{project_id?: int|null, item_id?: int|null, reason_id?: int|null, from?: string|null, to?: string|null, search?: string|null, deductions_only?: bool}
 */
final readonly class PpeRegister
{
    /** Either permission lets a user read a project's PPE. */
    public const array PERMISSIONS = ['ppe.view', 'hse.view'];

    public function __construct(private PermissionResolver $permissions) {}

    /** May the user read PPE on this project, or on any project when null? */
    public function canRead(User $user, ?int $projectId = null): bool
    {
        $permissions = $this->permissions->for($user);
        foreach (self::PERMISSIONS as $permission) {
            if ($permissions->has($permission, $projectId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Projects whose PPE the user may read; null means all of them.
     *
     * @return list<int>|null
     */
    public function projectIds(User $user): ?array
    {
        $permissions = $this->permissions->for($user);
        $ids = [];
        foreach (self::PERMISSIONS as $permission) {
            $some = $permissions->projectIdsWith($permission);
            if ($some === null) {
                return null;
            }
            $ids = [...$ids, ...$some];
        }

        return array_values(array_unique($ids));
    }

    /**
     * The rows, sorted and with everything the list and the Excel file show.
     *
     * @param  RegisterFilters  $filters
     * @return Builder<PpeIssueItem>
     */
    public function query(User $user, array $filters): Builder
    {
        return $this->base($user, $filters)
            ->select('ppe_issue_items.*')
            // The deduction belongs to the issue: show it on its first line only, so totals add up.
            ->selectRaw('case when ppe_issue_items.id = (select min(f.id) from ppe_issue_items f where f.ppe_issue_id = ppe_issue_items.ppe_issue_id and f.deleted_at is null) then 1 else 0 end as first_of_issue')
            ->with([
                'issue.project',
                'issue.reason',
                'issue.employee.position',
                'item',
                'variant',
            ])
            ->orderByDesc('ppe_issues.issued_on')
            ->orderByDesc('ppe_issues.id')
            ->orderBy('ppe_issue_items.id');
    }

    /**
     * Number of lines, pieces given and deductions (AED) for the same filters.
     *
     * @param  RegisterFilters  $filters
     * @return array{lines: int, qty: int, deductions: float}
     */
    public function totals(User $user, array $filters): array
    {
        $base = $this->base($user, $filters);

        return [
            'lines' => (clone $base)->count(),
            'qty' => (int) (clone $base)->sum('ppe_issue_items.qty'),
            'deductions' => round((float) PpeIssue::query()
                ->whereIn('id', (clone $base)->select('ppe_issue_items.ppe_issue_id'))
                ->sum('deduction_amount'), 2),
        ];
    }

    /**
     * @param  RegisterFilters  $filters
     * @return Builder<PpeIssueItem>
     */
    private function base(User $user, array $filters): Builder
    {
        $projectIds = $this->projectIds($user);
        $search = trim((string) ($filters['search'] ?? ''));
        $like = $search === '' ? null : '%'.addcslashes($search, '\\%_').'%';

        // Workers the user may see (ProjectScope), optionally matching the search.
        $workers = Employee::query()
            ->select('employees.id')
            ->when($like !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('employees.full_name', 'like', $like)
                ->orWhere('employees.employee_no', 'like', $like)));

        return PpeIssueItem::query()
            ->join('ppe_issues', 'ppe_issues.id', '=', 'ppe_issue_items.ppe_issue_id')
            ->whereNull('ppe_issues.deleted_at')
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('ppe_issues.project_id', $projectIds))
            ->whereIn('ppe_issues.employee_id', $workers)
            ->when($filters['project_id'] ?? null, fn (Builder $q, int $id) => $q->where('ppe_issues.project_id', $id))
            ->when($filters['item_id'] ?? null, fn (Builder $q, int $id) => $q->where('ppe_issue_items.ppe_item_id', $id))
            ->when($filters['reason_id'] ?? null, fn (Builder $q, int $id) => $q->where('ppe_issues.ppe_reason_id', $id))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('ppe_issues.issued_on', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('ppe_issues.issued_on', '<=', $to))
            ->when($filters['deductions_only'] ?? false, fn (Builder $q) => $q->whereNotNull('ppe_issues.deduction_amount'));
    }
}

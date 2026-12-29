<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\PpeIssueItem;
use App\Models\User;
use App\Services\Compliance\ComplianceWindow;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The Expiring PPE page: PPE workers hold now (PpeHeldLines, the same rows as
 * the daily PPE expiry alert) that has expired or expires within `days`,
 * the latest given first. A worker belongs to their current project, like the alerts,
 * since that site gives the new PPE.
 *
 * Rows are limited to active employees the user may see (ProjectScope) whose
 * current project is one where the user holds the given
 * permission (PPE reports: View or Export).
 *
 * @phpstan-type ExpiringFilters array{project_id?: int|null, item_id?: int|null, status?: string|null, days?: int|null, search?: string|null}
 */
final readonly class PpeExpiring
{
    public const string EXPIRED = 'expired';

    public const string DUE_SOON = 'due_soon';

    public function __construct(private PermissionResolver $permissions, private ComplianceWindow $window) {}

    /** "Expires within" when none is picked: the app's due-soon window (Settings). */
    public function defaultDays(): int
    {
        return $this->window->dueSoonDays();
    }

    /**
     * @param  ExpiringFilters  $filters
     * @return Builder<PpeIssueItem>
     */
    public function query(User $user, string $permission, array $filters, CarbonImmutable $today): Builder
    {
        return $this->base($user, $permission, $filters, $today)
            ->select('ppe_issue_items.*')
            ->with(['issue.employee.position', 'issue.employee.currentProject', 'issue.project', 'item', 'variant'])
            ->orderByDesc('i.issued_on')
            ->orderByDesc('ppe_issue_items.id');
    }

    /**
     * How many rows have expired and how many are due soon, for the same
     * filters whatever status is picked.
     *
     * @param  ExpiringFilters  $filters
     * @return array{expired: int, due_soon: int}
     */
    public function totals(User $user, string $permission, array $filters, CarbonImmutable $today): array
    {
        $base = $this->base($user, $permission, [...$filters, 'status' => null], $today);
        $from = $today->toDateString();

        return [
            self::EXPIRED => (clone $base)->where('ppe_issue_items.expires_on', '<', $from)->count(),
            self::DUE_SOON => (clone $base)->where('ppe_issue_items.expires_on', '>=', $from)->count(),
        ];
    }

    /**
     * @param  ExpiringFilters  $filters
     * @return Builder<PpeIssueItem>
     */
    private function base(User $user, string $permission, array $filters, CarbonImmutable $today): Builder
    {
        $projectIds = $this->permissions->for($user)->projectIdsWith($permission);
        $from = $today->toDateString();
        $until = $today->addDays(($filters['days'] ?? null) ?? $this->defaultDays())->addDay()->toDateString(); // exclusive
        $status = $filters['status'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));
        $like = $search === '' ? null : '%'.addcslashes($search, '\\%_').'%';

        // Workers the user may see (ProjectScope: employees.list.view).
        $visible = Employee::query()->select('employees.id');

        /** @var Builder<PpeIssueItem> $query */
        $query = PpeHeldLines::apply(PpeIssueItem::query());

        return $query
            ->join('employees as e', 'e.id', '=', 'i.employee_id')
            ->whereNull('e.deleted_at')
            ->where('e.company_id', $user->company_id)
            ->where('e.status', EmployeeStatus::Active->value)
            ->whereIn('i.employee_id', $visible)
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('e.current_project_id', $projectIds))
            ->where('ppe_issue_items.expires_on', '<', $until)
            ->when($status === self::EXPIRED, fn (Builder $q) => $q->where('ppe_issue_items.expires_on', '<', $from))
            ->when($status === self::DUE_SOON, fn (Builder $q) => $q->where('ppe_issue_items.expires_on', '>=', $from))
            ->when($filters['project_id'] ?? null, fn (Builder $q, int $id) => $q->where('e.current_project_id', $id))
            ->when($filters['item_id'] ?? null, fn (Builder $q, int $id) => $q->where('ppe_issue_items.ppe_item_id', $id))
            ->when($like !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('e.full_name', 'like', $like)
                ->orWhere('e.employee_no', 'like', $like)));
    }
}

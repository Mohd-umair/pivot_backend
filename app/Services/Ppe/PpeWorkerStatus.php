<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Enums\ComplianceStatus;
use App\Models\Employee;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Services\Compliance\ComplianceWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What PPE a worker holds now, item by item: the latest line of each item
 * (not returned, issue not deleted), when it expires and its status, so the
 * storekeeper sees at a glance what is due before giving more.
 *
 * Status uses the app's compliance words and due-soon window (Settings):
 * Valid, Due soon, Overdue (expired), Missing (never given). An item without
 * validity stays Valid once given.
 *
 * @phpstan-type ItemStatus array{item: PpeItem, status: ComplianceStatus, last: PpeIssueItem|null, times_given: int}
 */
final readonly class PpeWorkerStatus
{
    public function __construct(private ComplianceWindow $window) {}

    /** @return list<ItemStatus> active items in settings order, plus inactive ones the worker holds */
    public function for(Employee $employee): array
    {
        /** @var Collection<int, PpeIssueItem> $lines newest first */
        $lines = PpeIssueItem::query()
            ->select('ppe_issue_items.*')
            ->join('ppe_issues', 'ppe_issues.id', '=', 'ppe_issue_items.ppe_issue_id')
            ->where('ppe_issues.employee_id', $employee->id)
            ->whereNull('ppe_issues.deleted_at')
            ->whereNull('ppe_issue_items.returned_on')
            ->with(['issue.project:id,public_id,code,name', 'issue.reason', 'variant'])
            ->orderByDesc('ppe_issues.issued_on')
            ->orderByDesc('ppe_issues.id')
            ->get();
        $byItem = $lines->groupBy('ppe_item_id');

        $items = PpeItem::withTrashed()
            ->where(fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))
            ->orWhereIn('id', $byItem->keys())
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        return array_values($items->map(function (PpeItem $item) use ($byItem): array {
            /** @var Collection<int, PpeIssueItem> $given */
            $given = $byItem->get($item->id, collect());
            $last = $given->first();

            return [
                'item' => $item,
                'status' => $this->status($last),
                'last' => $last,
                'times_given' => $given->count(),
            ];
        })->all());
    }

    /**
     * Of these items, the ones the worker still holds beyond the due-soon
     * window on $issuedOn: giving them again is early (a warning, not a ban).
     *
     * @param  list<int>  $itemIds
     * @return array<int, PpeIssueItem> item id => latest line
     */
    public function stillValid(Employee $employee, array $itemIds, string $issuedOn): array
    {
        return $this->stillValidFor([$employee->id], $itemIds, $issuedOn)[$employee->id] ?? [];
    }

    /**
     * The same check for several workers at once.
     *
     * @param  list<int>  $employeeIds
     * @param  list<int>  $itemIds
     * @return array<int, array<int, PpeIssueItem>> employee id => item id => latest line
     */
    public function stillValidFor(array $employeeIds, array $itemIds, string $issuedOn): array
    {
        $limit = CarbonImmutable::parse($issuedOn)->addDays($this->window->dueSoonDays() + 1)->toDateString();
        $held = [];
        foreach ($this->latestLines($employeeIds, $itemIds) as $employeeId => $lines) {
            foreach ($lines as $itemId => $line) {
                if ($line->expires_on !== null && $line->expires_on->toDateString() >= $limit) {
                    $held[$employeeId][$itemId] = $line;
                }
            }
        }

        return $held;
    }

    /**
     * How many of these workers hold each item, by status. Items nobody holds
     * are left out; the other workers were never given the item.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array{valid: int, due_soon: int, overdue: int}> by item id
     */
    public function counts(array $employeeIds): array
    {
        $counts = [];
        foreach ($this->latestLines($employeeIds, null) as $lines) {
            foreach ($lines as $itemId => $line) {
                $counts[$itemId] ??= ['valid' => 0, 'due_soon' => 0, 'overdue' => 0];
                match ($this->status($line)) {
                    ComplianceStatus::Overdue => $counts[$itemId]['overdue']++,
                    ComplianceStatus::DueSoon => $counts[$itemId]['due_soon']++,
                    default => $counts[$itemId]['valid']++,
                };
            }
        }

        return $counts;
    }

    /**
     * The line each of these workers got last of one item, to give the same size again.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, PpeIssueItem> by employee id; workers who never got it are left out
     */
    public function lastOf(array $employeeIds, int $itemId): array
    {
        return array_map(static fn (array $lines): PpeIssueItem => $lines[$itemId], $this->latestLines($employeeIds, [$itemId]));
    }

    /**
     * Newest line (not returned, issue not deleted) per worker and item.
     *
     * @param  list<int>  $employeeIds
     * @param  list<int>|null  $itemIds  null = every item
     * @return array<int, array<int, PpeIssueItem>> employee id => item id => line
     */
    private function latestLines(array $employeeIds, ?array $itemIds): array
    {
        $lines = PpeIssueItem::query()
            ->select('ppe_issue_items.*')
            ->join('ppe_issues', 'ppe_issues.id', '=', 'ppe_issue_items.ppe_issue_id')
            ->whereIn('ppe_issues.employee_id', $employeeIds)
            ->whereNull('ppe_issues.deleted_at')
            ->whereNull('ppe_issue_items.returned_on')
            ->when($itemIds !== null, fn ($q) => $q->whereIn('ppe_issue_items.ppe_item_id', $itemIds))
            ->with(['issue', 'variant'])
            ->orderByDesc('ppe_issues.issued_on')
            ->orderByDesc('ppe_issues.id')
            ->get();

        $latest = [];
        foreach ($lines as $line) {
            $latest[(int) $line->issue?->employee_id][$line->ppe_item_id] ??= $line;
        }

        return $latest;
    }

    /** Whole days until the line expires: 0 = today, negative = expired; null = never expires. */
    public function daysLeft(PpeIssueItem $line): ?int
    {
        return $line->expires_on === null
            ? null
            : (int) $this->window->today()->diffInDays(CarbonImmutable::parse($line->expires_on->toDateString(), $this->window->today()->timezone));
    }

    /** Valid, due soon, overdue (expired) or missing (never given). */
    public function status(?PpeIssueItem $last): ComplianceStatus
    {
        if ($last === null) {
            return ComplianceStatus::Missing;
        }

        return $last->expires_on === null
            ? ComplianceStatus::Valid
            : $this->window->status($last->expires_on->toImmutable());
    }
}

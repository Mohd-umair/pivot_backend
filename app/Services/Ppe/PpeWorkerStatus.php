<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Enums\ComplianceStatus;
use App\Models\Employee;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Services\Compliance\ComplianceWindow;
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

    private function status(?PpeIssueItem $last): ComplianceStatus
    {
        if ($last === null) {
            return ComplianceStatus::Missing;
        }

        return $last->expires_on === null
            ? ComplianceStatus::Valid
            : $this->window->status($last->expires_on->toImmutable());
    }
}

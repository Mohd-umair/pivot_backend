<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Models\Employee;
use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use Illuminate\Support\Facades\DB;

/**
 * PPE handed to a worker (new or transferred from another project), with its
 * lines (item, quantity, size). Lines are kept in step with the request:
 * removed lines are soft-deleted, and a line that comes back is restored
 * (the (issue, item, size) key is unique, deleted rows included).
 *
 * @phpstan-type PpeLine array{ppe_item_id: int, qty: int, size?: string|null}
 * @phpstan-type PpeData array{issue_type: string, issued_on: string, items: list<PpeLine>}
 */
final readonly class PpeIssueService
{
    /** @param PpeData $data */
    public function issue(Employee $employee, array $data): PpeIssue
    {
        return DB::transaction(function () use ($employee, $data): PpeIssue {
            $issue = PpeIssue::query()->create([
                'employee_id' => $employee->id,
                'project_id' => HseProject::of($employee),
                'issue_type' => $data['issue_type'],
                'issued_on' => $data['issued_on'],
            ]);
            $this->syncItems($issue, $data['items']);

            return $issue;
        });
    }

    /** @param array<string, mixed> $data validated subset of PpeData */
    public function update(PpeIssue $issue, array $data): PpeIssue
    {
        return DB::transaction(function () use ($issue, $data): PpeIssue {
            $issue->update(array_intersect_key($data, array_flip(['issue_type', 'issued_on'])));
            if (isset($data['items']) && is_array($data['items'])) {
                /** @var list<PpeLine> $items */
                $items = $data['items'];
                $this->syncItems($issue, $items);
            }

            return $issue;
        });
    }

    public function delete(PpeIssue $issue): void
    {
        $issue->delete(); // lines stay with their (deleted) issue
    }

    /** @param list<PpeLine> $lines */
    private function syncItems(PpeIssue $issue, array $lines): void
    {
        // The same item and size twice in one request is one line with the quantities added.
        $merged = [];
        foreach ($lines as $line) {
            $size = trim((string) ($line['size'] ?? ''));
            $key = $line['ppe_item_id'].'|'.mb_strtoupper($size);
            $merged[$key] ??= ['ppe_item_id' => $line['ppe_item_id'], 'size' => $size === '' ? null : $size, 'qty' => 0];
            $merged[$key]['qty'] += $line['qty'];
        }

        $keep = [];
        foreach ($merged as $line) {
            $row = PpeIssueItem::withTrashed()
                ->where('ppe_issue_id', $issue->id)
                ->where('ppe_item_id', $line['ppe_item_id'])
                ->when($line['size'] === null, fn ($q) => $q->whereNull('size'), fn ($q) => $q->where('size', $line['size']))
                ->first();

            if ($row === null) {
                $row = PpeIssueItem::query()->create([...$line, 'ppe_issue_id' => $issue->id]);
            } else {
                if ($row->trashed()) {
                    $row->restore();
                }
                $row->update(['qty' => $line['qty']]);
            }
            $keep[] = $row->id;
        }

        PpeIssueItem::query()
            ->where('ppe_issue_id', $issue->id)
            ->whereNotIn('id', $keep)
            ->get()
            ->each(fn (PpeIssueItem $item) => $item->delete());
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;
use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\PpeReason;
use App\Models\Subcontractor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PPE handed to a worker (new or transferred from another project), with its
 * lines (item, variant, quantity, size). Lines are kept in step with the
 * request: removed lines are soft-deleted, and a line that comes back is
 * restored (the (issue, item, variant, size) key is unique, deleted rows included).
 *
 * Each line expires on the issue date + its item's validity days (none = never).
 * A reason the worker pays for keeps the amount: the one typed, else the
 * reason's usual amount, copied so later changes to the reason leave it alone.
 *
 * @phpstan-type PpeLine array{ppe_item_id: int, ppe_item_variant_id?: int|null, qty: int, size?: string|null, workers?: array<string, array{ppe_item_variant_id: int|null, size: string|null, qty: int}>}
 * @phpstan-type PpeData array{issue_type: string, issued_on: string, items: list<PpeLine>, ppe_reason_id?: int|null, deduction_amount?: float|int|string|null, remarks?: string|null}
 */
final readonly class PpeIssueService
{
    private const ISSUE_FIELDS = ['issue_type', 'issued_on', 'ppe_reason_id', 'deduction_amount', 'remarks', 'worker_name', 'worker_id_no'];

    /** @param PpeData $data */
    public function issue(Employee $employee, array $data): PpeIssue
    {
        return DB::transaction(function () use ($employee, $data): PpeIssue {
            $issue = PpeIssue::query()->create([
                ...$this->issueValues($data, null),
                'employee_id' => $employee->id,
                'project_id' => HseProject::of($employee),
            ]);
            $this->syncItems($issue, $data['items']);

            return $issue;
        });
    }

    /**
     * The same PPE for several workers, one issue each; all of them or none.
     * A line's `workers` (employee public id => variant, size, qty) replaces the
     * line's own variant, size and quantity for those workers.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  PpeData  $data
     * @param  array<int, list<int>>  $skip  employee id => item ids not to give this worker
     * @return list<string> public ids of the saved issues, one per worker who got something
     */
    public function issueToMany(Collection $employees, array $data, array $skip = []): array
    {
        return DB::transaction(function () use ($employees, $data, $skip): array {
            $saved = [];
            foreach ($employees as $employee) {
                $items = [];
                foreach ($data['items'] as $line) {
                    if (! in_array($line['ppe_item_id'], $skip[$employee->id] ?? [], true)) {
                        $own = $line['workers'][$employee->public_id] ?? [];
                        unset($line['workers']);
                        $items[] = [...$line, ...$own];
                    }
                }
                if ($items !== []) {
                    $saved[] = $this->issue($employee, [...$data, 'items' => $items])->public_id;
                }
            }

            return $saved;
        });
    }

    /**
     * PPE for a subcontractor worker (not in the employee list) on a project.
     * The company is found by name, or added. No employee, so no expiry alerts.
     *
     * @param  PpeData&array{subcontractor: string, worker_name: string, worker_id_no?: string|null}  $data
     */
    public function issueToSubcontractor(int $projectId, array $data): PpeIssue
    {
        return DB::transaction(function () use ($projectId, $data): PpeIssue {
            $issue = PpeIssue::query()->create([
                ...$this->issueValues($data, null),
                'employee_id' => null,
                'subcontractor_id' => Subcontractor::named($data['subcontractor'])->id,
                'project_id' => $projectId,
            ]);
            $this->syncItems($issue, $data['items']);

            return $issue;
        });
    }

    /** @param array<string, mixed> $data validated subset of PpeData */
    public function update(PpeIssue $issue, array $data): PpeIssue
    {
        return DB::transaction(function () use ($issue, $data): PpeIssue {
            $values = $this->issueValues($data, $issue);
            if ($issue->employee_id === null && isset($data['subcontractor']) && is_string($data['subcontractor'])) {
                $values['subcontractor_id'] = Subcontractor::named($data['subcontractor'])->id;
            }
            $issue->update($values);
            if (isset($data['items']) && is_array($data['items'])) {
                /** @var list<PpeLine> $items */
                $items = $data['items'];
                $this->syncItems($issue, $items);
            } elseif ($issue->wasChanged('issued_on')) {
                $this->refreshExpiry($issue);
            }

            return $issue;
        });
    }

    public function delete(PpeIssue $issue): void
    {
        $issue->delete(); // lines stay with their (deleted) issue
    }

    /**
     * The issue's own columns from the request, with the deduction worked out.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function issueValues(array $data, ?PpeIssue $current): array
    {
        $values = array_intersect_key($data, array_flip(self::ISSUE_FIELDS));
        if (! array_key_exists('ppe_reason_id', $values) && ! array_key_exists('deduction_amount', $values)) {
            return $values;
        }

        $reasonId = array_key_exists('ppe_reason_id', $values) ? $values['ppe_reason_id'] : $current?->ppe_reason_id;
        $reason = is_int($reasonId) ? PpeReason::withTrashed()->find($reasonId) : null;
        $typed = $values['deduction_amount'] ?? null;

        $values['deduction_amount'] = match (true) {
            $reason === null || ! $reason->deducts => null,
            $typed !== null => $typed,
            array_key_exists('ppe_reason_id', $values) => $reason->deduction_amount, // new reason: its usual amount
            default => $current?->deduction_amount,
        };

        return $values;
    }

    /** @param list<PpeLine> $lines */
    private function syncItems(PpeIssue $issue, array $lines): void
    {
        $items = PpeItem::withTrashed()->whereIn('id', array_column($lines, 'ppe_item_id'))->get()->keyBy('id');
        $variants = PpeItemVariant::withTrashed()
            ->whereIn('id', array_filter(array_column($lines, 'ppe_item_variant_id')))
            ->get()->keyBy('id');

        // The same item, variant and size twice in one request is one line with the quantities added.
        $merged = [];
        foreach ($lines as $line) {
            $variantId = $line['ppe_item_variant_id'] ?? null;
            if ($variantId !== null && $variants->get($variantId)?->ppe_item_id !== $line['ppe_item_id']) {
                throw new DomainRuleViolation('A chosen colour or size does not belong to its item.');
            }
            $size = trim((string) ($line['size'] ?? ''));
            if ($size === '' && $variantId !== null) {
                $size = (string) $variants->get($variantId)?->size; // the variant's size when none was typed
            }
            $key = $line['ppe_item_id'].'|'.($variantId ?? '').'|'.mb_strtoupper($size);
            $merged[$key] ??= [
                'ppe_item_id' => $line['ppe_item_id'],
                'ppe_item_variant_id' => $variantId,
                'size' => $size === '' ? null : $size,
                'qty' => 0,
            ];
            $merged[$key]['qty'] += $line['qty'];
        }

        $keep = [];
        foreach ($merged as $line) {
            $expiresOn = $this->expiresOn($issue, $items->get($line['ppe_item_id']));
            $row = PpeIssueItem::withTrashed()
                ->where('ppe_issue_id', $issue->id)
                ->where('ppe_item_id', $line['ppe_item_id'])
                ->when($line['ppe_item_variant_id'] === null, fn ($q) => $q->whereNull('ppe_item_variant_id'), fn ($q) => $q->where('ppe_item_variant_id', $line['ppe_item_variant_id']))
                ->when($line['size'] === null, fn ($q) => $q->whereNull('size'), fn ($q) => $q->where('size', $line['size']))
                ->first();

            if ($row === null) {
                $row = PpeIssueItem::query()->create([...$line, 'ppe_issue_id' => $issue->id, 'expires_on' => $expiresOn]);
            } else {
                if ($row->trashed()) {
                    $row->restore();
                }
                $row->update(['qty' => $line['qty'], 'expires_on' => $expiresOn]);
            }
            $keep[] = $row->id;
        }

        PpeIssueItem::query()
            ->where('ppe_issue_id', $issue->id)
            ->whereNotIn('id', $keep)
            ->get()
            ->each(fn (PpeIssueItem $item) => $item->delete());
    }

    /** The issue date moved: every line's expiry moves with it. */
    private function refreshExpiry(PpeIssue $issue): void
    {
        $issue->items()->with('item')->get()->each(
            fn (PpeIssueItem $line) => $line->update(['expires_on' => $this->expiresOn($issue, $line->item)])
        );
    }

    private function expiresOn(PpeIssue $issue, ?PpeItem $item): ?string
    {
        if ($item?->validity_days === null) {
            return null;
        }

        return CarbonImmutable::parse($issue->issued_on)->addDays($item->validity_days)->toDateString();
    }
}

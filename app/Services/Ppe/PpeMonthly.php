<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Enums\PpeIssueType;
use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\PpeReason;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The monthly PPE report: what was given in a month (per item and colour /
 * size, per reason, per project) and the deductions, like the sites' monthly
 * issuance sheets ("YELLOW HELMET ISSUED QTY." ...).
 *
 * It reads the same lines as the PPE register, on the projects where the user
 * holds the given permission (PPE reports: View or Export). PPE a worker brought from another project
 * ("transferred") was not given here, so the counts leave it out; a deduction
 * on such an issue still shows in the deductions list.
 *
 * @phpstan-type MonthFilters array{project_id?: int|null, from: string, to: string, workers?: string|null}
 * @phpstan-type ItemRow array{item: PpeItem, variant: PpeItemVariant|null, employees: int, subcontractors: int, total: int}
 * @phpstan-type ReasonRow array{reason: PpeReason|null, issues: int, qty: int, deductions: float}
 * @phpstan-type ProjectRow array{project: Project, issues: int, qty: int, deductions: float}
 * @phpstan-type Totals array{issues: int, workers: int, qty: int, deductions: float, deduction_count: int}
 */
final readonly class PpeMonthly
{
    public function __construct(private PpeRegister $register) {}

    /**
     * Pieces given per item and colour / size, to our employees and to subcontractor workers.
     *
     * @param  MonthFilters  $filters
     * @return list<ItemRow>
     */
    public function items(User $user, string $permission, array $filters): array
    {
        $sums = $this->given($user, $permission, $filters)
            ->groupBy('ppe_issue_items.ppe_item_id', 'ppe_issue_items.ppe_item_variant_id')
            ->selectRaw('ppe_issue_items.ppe_item_id as item_id, ppe_issue_items.ppe_item_variant_id as variant_id')
            ->selectRaw('sum(case when ppe_issues.employee_id is not null then ppe_issue_items.qty else 0 end) as employees')
            ->selectRaw('sum(case when ppe_issues.employee_id is null then ppe_issue_items.qty else 0 end) as subcontractors')
            ->toBase()
            ->get();

        $items = PpeItem::withTrashed()->whereIn('id', $sums->pluck('item_id'))->get()->keyBy('id');
        $variants = PpeItemVariant::withTrashed()->whereIn('id', $sums->pluck('variant_id')->filter())->get()->keyBy('id');

        $rows = [];
        foreach ($sums as $sum) {
            $item = $items->get((int) $sum->item_id);
            if ($item === null) {
                continue;
            }
            $rows[] = [
                'item' => $item,
                'variant' => $sum->variant_id === null ? null : $variants->get((int) $sum->variant_id),
                'employees' => (int) $sum->employees,
                'subcontractors' => (int) $sum->subcontractors,
                'total' => (int) $sum->employees + (int) $sum->subcontractors,
            ];
        }

        // Items in their list order, "no colour / size" first, then by label.
        usort($rows, static fn (array $a, array $b): int => [$a['item']->sort_order, $a['item']->name, $a['variant']?->label() ?? '']
            <=> [$b['item']->sort_order, $b['item']->name, $b['variant']?->label() ?? '']);

        return $rows;
    }

    /**
     * Times PPE was given, pieces and deductions per reason, in the reasons' list order.
     *
     * @param  MonthFilters  $filters
     * @return list<ReasonRow>
     */
    public function reasons(User $user, string $permission, array $filters): array
    {
        $rows = $this->grouped($user, $permission, $filters, 'ppe_reason_id');
        $reasons = PpeReason::withTrashed()->whereIn('id', array_filter(array_keys($rows)))->get()->keyBy('id');

        $out = [];
        foreach ($rows as $id => $row) {
            $out[] = ['reason' => $id === 0 ? null : $reasons->get($id), ...$row];
        }
        usort($out, static fn (array $a, array $b): int => [$a['reason'] === null ? 1 : 0, $a['reason']?->sort_order ?? 0, $a['reason']?->name ?? '']
            <=> [$b['reason'] === null ? 1 : 0, $b['reason']?->sort_order ?? 0, $b['reason']?->name ?? '']);

        return $out;
    }

    /**
     * The same counts per project, by project number.
     *
     * @param  MonthFilters  $filters
     * @return list<ProjectRow>
     */
    public function projects(User $user, string $permission, array $filters): array
    {
        $rows = $this->grouped($user, $permission, $filters, 'project_id');
        $projects = Project::query()->withoutGlobalScopes()->whereIn('id', array_keys($rows))->get()->keyBy('id');

        $out = [];
        foreach ($rows as $id => $row) {
            $project = $projects->get($id);
            if ($project !== null) {
                $out[] = ['project' => $project, ...$row];
            }
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) $a['project']->code, (string) $b['project']->code));

        return $out;
    }

    /**
     * Totals for the month: times given, workers, pieces, and the deductions (count and AED).
     *
     * @param  MonthFilters  $filters
     * @return Totals
     */
    public function totals(User $user, string $permission, array $filters): array
    {
        $given = $this->given($user, $permission, $filters);
        $deductions = $this->deducted($user, $permission, $filters);

        return [
            'issues' => (int) (clone $given)->distinct()->count('ppe_issues.id'),
            // An employee, or a subcontractor worker by company and name.
            'workers' => DB::query()->fromSub(
                (clone $given)->toBase()->select('ppe_issues.employee_id', 'ppe_issues.subcontractor_id', 'ppe_issues.worker_name')->distinct(),
                'w',
            )->count(),
            'qty' => (int) (clone $given)->sum('ppe_issue_items.qty'),
            'deductions' => round((float) (clone $deductions)->sum('deduction_amount'), 2),
            'deduction_count' => (clone $deductions)->count(),
        ];
    }

    /**
     * Issues with a deduction in the month (one row per issue), newest first,
     * with what the list and the Excel file show.
     *
     * @param  MonthFilters  $filters
     * @return Builder<PpeIssue>
     */
    public function deductions(User $user, string $permission, array $filters): Builder
    {
        return $this->deducted($user, $permission, $filters)
            ->with([
                'project',
                'reason',
                'employee.position',
                'subcontractor',
                'items' => fn ($q) => $q->orderBy('id'),
                'items.item',
                'items.variant',
            ])
            ->orderByDesc('ppe_issues.issued_on')
            ->orderByDesc('ppe_issues.id');
    }

    /**
     * Issues with a deduction in the month, unsorted (for sums and counts).
     *
     * @param  MonthFilters  $filters
     * @return Builder<PpeIssue>
     */
    private function deducted(User $user, string $permission, array $filters): Builder
    {
        $lines = $this->register->lines($user, $permission, [...$filters, 'deductions_only' => true])->select('ppe_issue_items.ppe_issue_id');

        return PpeIssue::query()->whereIn('ppe_issues.id', $lines);
    }

    /**
     * Lines given on the project in the month (not brought from another project).
     *
     * @param  MonthFilters  $filters
     * @return Builder<PpeIssueItem>
     */
    private function given(User $user, string $permission, array $filters): Builder
    {
        return $this->register->lines($user, $permission, $filters)
            ->where('ppe_issues.issue_type', '!=', PpeIssueType::Transferred->value);
    }

    /**
     * Times given, pieces and deductions grouped by a column of the issue (0 = none).
     *
     * @param  MonthFilters  $filters
     * @return array<int, array{issues: int, qty: int, deductions: float}>
     */
    private function grouped(User $user, string $permission, array $filters, string $column): array
    {
        $given = $this->given($user, $permission, $filters);

        $pieces = (clone $given)
            ->groupBy("ppe_issues.{$column}")
            ->selectRaw("ppe_issues.{$column} as group_id, sum(ppe_issue_items.qty) as qty")
            ->toBase()
            ->pluck('qty', 'group_id');

        $issues = PpeIssue::query()
            ->whereIn('id', (clone $given)->select('ppe_issue_items.ppe_issue_id'))
            ->groupBy($column)
            ->selectRaw("{$column} as group_id, count(*) as issues, sum(deduction_amount) as deductions")
            ->toBase()
            ->get();

        $rows = [];
        foreach ($issues as $row) {
            $id = (int) ($row->group_id ?? 0);
            $rows[$id] = [
                'issues' => (int) $row->issues,
                'qty' => (int) $pieces->get((string) ($row->group_id ?? ''), 0),
                'deductions' => round((float) $row->deductions, 2),
            ];
        }

        return $rows;
    }
}

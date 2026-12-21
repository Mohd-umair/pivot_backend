<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Enums\PpeIssueType;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * A project's PPE stock, per item and colour / size:
 * allotted (sent by the central store) - given to its workers = balance.
 * PPE a worker brought from another project ("transferred") was not taken
 * from this project's stock, so it does not count. A negative balance means
 * more was given than the store sent (an allotment is missing or late).
 *
 * @phpstan-type StockRow array{item: PpeItem, variant: PpeItemVariant|null, allotted: int, given: int, balance: int}
 */
final readonly class PpeStock
{
    /** @return list<StockRow> */
    public function for(Project $project): array
    {
        $allotted = DB::table('ppe_allotment_items as l')
            ->join('ppe_allotments as a', 'a.id', '=', 'l.ppe_allotment_id')
            ->where('a.project_id', $project->id)
            ->whereNull('a.deleted_at')
            ->whereNull('l.deleted_at')
            ->groupBy('l.ppe_item_id', 'l.ppe_item_variant_id')
            ->selectRaw('l.ppe_item_id as item_id, l.ppe_item_variant_id as variant_id, sum(l.qty) as qty')
            ->get();

        $given = DB::table('ppe_issue_items as l')
            ->join('ppe_issues as i', 'i.id', '=', 'l.ppe_issue_id')
            ->where('i.project_id', $project->id)
            ->where('i.issue_type', '!=', PpeIssueType::Transferred->value)
            ->whereNull('i.deleted_at')
            ->whereNull('l.deleted_at')
            ->groupBy('l.ppe_item_id', 'l.ppe_item_variant_id')
            ->selectRaw('l.ppe_item_id as item_id, l.ppe_item_variant_id as variant_id, sum(l.qty) as qty')
            ->get();

        /** @var array<string, array{item_id: int, variant_id: int|null, allotted: int, given: int}> $rows */
        $rows = [];
        foreach (['allotted' => $allotted, 'given' => $given] as $column => $sums) {
            foreach ($sums as $sum) {
                $itemId = (int) $sum->item_id;
                $variantId = $sum->variant_id === null ? null : (int) $sum->variant_id;
                $key = $itemId.'|'.($variantId ?? '');
                $rows[$key] ??= ['item_id' => $itemId, 'variant_id' => $variantId, 'allotted' => 0, 'given' => 0];
                $rows[$key][$column] += (int) $sum->qty;
            }
        }

        $items = PpeItem::withTrashed()->whereIn('id', array_column($rows, 'item_id'))->get()->keyBy('id');
        $variants = PpeItemVariant::withTrashed()->whereIn('id', array_filter(array_column($rows, 'variant_id')))->get()->keyBy('id');

        $out = [];
        foreach ($rows as $row) {
            $item = $items->get($row['item_id']);
            if ($item === null) {
                continue;
            }
            $out[] = [
                'item' => $item,
                'variant' => $row['variant_id'] === null ? null : $variants->get($row['variant_id']),
                'allotted' => $row['allotted'],
                'given' => $row['given'],
                'balance' => $row['allotted'] - $row['given'],
            ];
        }

        // Items in their list order, "no colour / size" first, then by label.
        usort($out, static fn (array $a, array $b): int => [$a['item']->sort_order, $a['item']->name, $a['variant']?->label() ?? '']
            <=> [$b['item']->sort_order, $b['item']->name, $b['variant']?->label() ?? '']);

        return $out;
    }
}

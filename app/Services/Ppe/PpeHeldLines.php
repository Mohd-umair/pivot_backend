<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * The PPE a worker holds now: per worker and item, the newest line (a newer
 * issue of the item hides the older one), not returned, of an issue that is
 * not deleted, of an active item, with an expiry date. Shared by the PPE
 * expiry alert and the Expiring PPE page so both list the same rows.
 *
 * Expects a query on ppe_issue_items; joins ppe_issues as `i` and ppe_items as `t`.
 */
final class PpeHeldLines
{
    /**
     * @template TQuery of EloquentBuilder|QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function apply(EloquentBuilder|QueryBuilder $query): EloquentBuilder|QueryBuilder
    {
        return $query
            ->join('ppe_issues as i', 'i.id', '=', 'ppe_issue_items.ppe_issue_id')
            ->join('ppe_items as t', 't.id', '=', 'ppe_issue_items.ppe_item_id')
            ->whereNull('ppe_issue_items.returned_on')
            ->whereNotNull('ppe_issue_items.expires_on')
            ->whereNull('i.deleted_at')
            ->whereNotNull('i.employee_id')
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
    }
}

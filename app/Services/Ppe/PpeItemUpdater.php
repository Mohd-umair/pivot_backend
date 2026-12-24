<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Changes a PPE item. PPE already given keeps the expiry date it was given
 * with, unless the user asks to apply the item's validity to it as well: then
 * every line not returned expires on its own issue date + the validity
 * (none = never), so the Expiring PPE page, the alerts and the worker's PPE
 * status follow.
 */
final readonly class PpeItemUpdater
{
    /**
     * @param  array<string, mixed>  $values
     * @return int lines already given whose expiry date changed
     */
    public function update(PpeItem $item, array $values, bool $applyToGiven): int
    {
        return DB::transaction(function () use ($item, $values, $applyToGiven): int {
            $item->update($values);

            return $applyToGiven ? $this->refreshGiven($item) : 0;
        });
    }

    /**
     * One update per issue date, since an item can have thousands of lines.
     * That skips model events, so the author and the audit entry are written here.
     */
    private function refreshGiven(PpeItem $item): int
    {
        $lines = fn () => PpeIssueItem::query()->where('ppe_item_id', $item->id)->whereNull('returned_on');
        $dates = PpeIssue::query()->whereIn('id', $lines()->select('ppe_issue_id'))
            ->toBase()->distinct()->pluck('issued_on');
        $model = new PpeIssueItem;

        $changed = 0;
        foreach ($dates as $issuedOn) {
            $expiresOn = $item->validity_days === null ? null
                : $model->fromDateTime(CarbonImmutable::parse((string) $issuedOn)->addDays($item->validity_days));

            $changed += $lines()
                ->whereIn('ppe_issue_id', PpeIssue::query()->select('id')->where('issued_on', $issuedOn))
                ->where(fn ($q) => $expiresOn === null
                    ? $q->whereNotNull('expires_on')
                    : $q->whereNull('expires_on')->orWhere('expires_on', '!=', $expiresOn))
                ->update(['expires_on' => $expiresOn, 'updated_by' => Auth::id()]);
        }

        if ($changed > 0) {
            activity('lookups')->performedOn($item)->event('validity_applied')
                ->withProperties(['validity_days' => $item->validity_days, 'lines' => $changed])
                ->log('Validity applied to PPE already given');
        }

        return $changed;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\HseRefs;
use App\Models\PpeIssueItem;
use App\Services\Ppe\PpeExpiring;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the Expiring PPE page: a worker, the item they hold and when it
 * expires. `project` is the worker's current project; `days_left` is negative
 * once it has expired.
 *
 * @property PpeIssueItem $resource
 */
final class PpeExpiringLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = $this->resource;
        $issue = $line->issue;
        $employee = $issue->employee;
        $daysLeft = self::daysLeft($line);

        return [
            'employee' => $employee === null ? null : [
                'id' => $employee->public_id,
                'employee_no' => $employee->employee_no,
                'full_name' => $employee->full_name,
                'position' => $employee->position?->title,
            ],
            'project' => HseRefs::project($employee?->currentProject),
            'item' => HseRefs::lookup($line->item),
            'variant' => $line->variant?->label(),
            'size' => $line->size,
            'qty' => $line->qty,
            'issued_on' => $issue->issued_on->toDateString(),
            'issued_project' => HseRefs::project($issue->project),
            'expires_on' => $line->expires_on?->toDateString(),
            'days_left' => $daysLeft,
            'status' => $daysLeft < 0 ? PpeExpiring::EXPIRED : PpeExpiring::DUE_SOON,
        ];
    }

    /** Whole days from today (Dubai) to the expiry date; negative once expired. */
    public static function daysLeft(PpeIssueItem $line): int
    {
        $today = CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
        $expires = CarbonImmutable::parse((string) $line->expires_on?->toDateString(), (string) config('induction.timezone'));

        return (int) round($today->diffInDays($expires, false));
    }
}

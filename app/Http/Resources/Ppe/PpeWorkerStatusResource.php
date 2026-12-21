<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Enums\ComplianceStatus;
use App\Http\Resources\Hse\HseRefs;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One PPE item for one worker: status and the latest time it was given.
 *
 * @property array{item: PpeItem, status: ComplianceStatus, last: PpeIssueItem|null, times_given: int} $resource
 */
final class PpeWorkerStatusResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        ['item' => $item, 'status' => $status, 'last' => $last, 'times_given' => $times] = $this->resource;
        $issue = $last?->issue;

        return [
            'item' => ['id' => $item->public_id, 'name' => $item->name, 'validity_days' => $item->validity_days, 'unit' => $item->unit],
            // valid | due_soon | overdue (expired) | missing (never given)
            'status' => $status->value,
            'times_given' => $times,
            'last' => $last === null || $issue === null ? null : [
                'issue_id' => $issue->public_id,
                'issued_on' => $issue->issued_on->toDateString(),
                'project' => HseRefs::project($issue->project),
                'reason' => HseRefs::lookup($issue->reason),
                'variant' => $last->variant?->label(),
                'size' => $last->size,
                'qty' => $last->qty,
                'expires_on' => $last->expires_on?->toDateString(),
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\HseRefs;
use App\Models\PpeIssueItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the PPE register: one item given to one worker.
 *
 * @property PpeIssueItem $resource
 */
final class PpeRegisterLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = $this->resource;
        $issue = $line->issue;
        $employee = $issue->employee;

        return [
            'issue_id' => $issue->public_id,
            'issued_on' => $issue->issued_on->toDateString(),
            'project' => HseRefs::project($issue->project),
            'employee' => $employee === null ? null : [
                'id' => $employee->public_id,
                'employee_no' => $employee->employee_no,
                'full_name' => $employee->full_name,
                'position' => $employee->position?->title,
            ],
            // A subcontractor worker (employee is null then).
            'subcontractor' => $issue->subcontractor === null ? null : [
                'name' => $issue->subcontractor->name,
                'worker_name' => $issue->worker_name,
                'worker_id_no' => $issue->worker_id_no,
            ],
            'item' => HseRefs::lookup($line->item),
            'variant' => $line->variant?->label(),
            'erp_item_code' => $line->variant?->erp_item_code,
            'size' => $line->size,
            'qty' => $line->qty,
            'expires_on' => $line->expires_on?->toDateString(),
            'returned_on' => $line->returned_on?->toDateString(),
            'reason' => HseRefs::lookup($issue->reason),
            // On the issue's first line only (one deduction per issue).
            'deduction_amount' => PpeRegisterRow::deduction($line),
            'remarks' => $issue->remarks,
        ];
    }
}

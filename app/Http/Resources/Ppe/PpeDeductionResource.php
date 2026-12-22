<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\HseRefs;
use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One deduction: PPE a worker (or a subcontractor) pays for, with what was given.
 *
 * @property PpeIssue $resource
 */
final class PpeDeductionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $issue = $this->resource;
        $employee = $issue->employee;

        return [
            'id' => $issue->public_id,
            'issued_on' => $issue->issued_on->toDateString(),
            'project' => HseRefs::project($issue->project),
            'employee' => $employee === null ? null : [
                'id' => $employee->public_id,
                'employee_no' => $employee->employee_no,
                'full_name' => $employee->full_name,
                'position' => $employee->position?->title,
            ],
            // A subcontractor worker (employee is null then): the subcontractor is charged.
            'subcontractor' => $issue->subcontractor === null ? null : [
                'name' => $issue->subcontractor->name,
                'worker_name' => $issue->worker_name,
                'worker_id_no' => $issue->worker_id_no,
            ],
            'items' => $issue->items->map(static fn (PpeIssueItem $line): array => [
                'description' => PpeRegisterRow::description($line),
                'size' => $line->size,
                'qty' => $line->qty,
            ])->values()->all(),
            'items_text' => self::itemsText($issue),
            'reason' => HseRefs::lookup($issue->reason),
            'amount' => (float) $issue->deduction_amount,
            'remarks' => $issue->remarks,
        ];
    }

    /** "Safety shoes (44), Safety vest x2": what was given, on one line. */
    public static function itemsText(PpeIssue $issue): string
    {
        return $issue->items->map(static function (PpeIssueItem $line): string {
            $text = PpeRegisterRow::description($line);
            $size = $line->size;
            if ($size !== null && $size !== '' && ! str_contains($text, $size)) {
                $text .= " ({$size})";
            }

            return $line->qty > 1 ? "{$text} x{$line->qty}" : $text;
        })->implode(', ');
    }
}

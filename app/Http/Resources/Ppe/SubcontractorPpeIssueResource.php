<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\PpeIssueResource;
use App\Models\PpeIssue;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PPE given to a subcontractor worker: an employee issue's fields plus the
 * company and the worker's name and ID.
 *
 * @property PpeIssue $resource
 */
final class SubcontractorPpeIssueResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $issue = $this->resource;

        return [
            ...(new PpeIssueResource($issue))->toArray($request),
            'subcontractor' => $issue->subcontractor === null ? null : [
                'id' => $issue->subcontractor->public_id,
                'name' => $issue->subcontractor->name,
            ],
            'worker_name' => $issue->worker_name,
            'worker_id_no' => $issue->worker_id_no,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property ImportBatch $resource */
final class ImportBatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $b = $this->resource;
        $processed = $b->ok_rows + $b->failed_rows;
        $summary = $b->summary ?? [];

        unset($summary['confirmed_by'], $summary['options']); // internal ids

        return [
            'id' => $b->public_id,
            'status' => $b->status->value,
            'file_name' => $b->file?->original_name,
            'total_rows' => $b->total_rows,
            'ok_rows' => $b->ok_rows,
            'failed_rows' => $b->failed_rows,
            'progress' => $b->total_rows > 0 ? min(100, (int) floor($processed * 100 / $b->total_rows)) : null,
            'summary' => $summary === [] ? null : $summary,
            'created_by' => ($creator = User::query()->find($b->created_by)) ? $creator->name : null,
            'created_at' => $b->created_at?->toIso8601String(),
            'started_at' => $b->started_at?->toIso8601String(),
            'finished_at' => $b->finished_at?->toIso8601String(),
        ];
    }
}

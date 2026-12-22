<?php

declare(strict_types=1);

namespace App\Http\Resources\Erp;

use App\Models\ErpSyncRun;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property ErpSyncRun $resource */
final class ErpSyncRunResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            'id' => $r->public_id,
            'trigger' => $r->trigger->value,
            'status' => $r->status->value,
            'dry_run' => $r->dry_run,
            'counts' => $r->counts,
            'errors_count' => $this->whenCounted('errors'),
            'message' => $r->message,
            'started_by' => $r->created_by === null ? null : User::query()->withTrashed()->whereKey($r->created_by)->value('name'),
            'created_at' => $r->created_at?->toIso8601String(),
            'started_at' => $r->started_at?->toIso8601String(),
            'finished_at' => $r->finished_at?->toIso8601String(),
        ];
    }
}

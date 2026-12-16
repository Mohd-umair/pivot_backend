<?php

declare(strict_types=1);

namespace App\Http\Resources\Medical;

use App\Http\Resources\FileResource;
use App\Models\HealthRegister;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The employee's health register and its scanned copy (file metadata only;
 * the bytes come from the logged GET /files/{id}).
 *
 * @property HealthRegister $resource
 */
final class HealthRegisterResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            'id' => $r->public_id,
            'opened_on' => $r->opened_on->toDateString(),
            'kept_by' => $r->kept_by,
            'file' => FileResource::brief($r->loadMissing('file')->file),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }
}

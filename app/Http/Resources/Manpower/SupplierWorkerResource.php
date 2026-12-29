<?php

declare(strict_types=1);

namespace App\Http\Resources\Manpower;

use App\Http\Resources\ProjectResource;
use App\Models\SupplierWorker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupplierWorker */
final class SupplierWorkerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'punch_no' => $this->punch_no,
            'name' => $this->name,
            'supplier' => ['id' => $this->supplier->public_id, 'name' => $this->supplier->name],
            'trade' => $this->trade,
            'project' => new ProjectResource($this->project),
            'is_active' => $this->is_active,
        ];
    }
}

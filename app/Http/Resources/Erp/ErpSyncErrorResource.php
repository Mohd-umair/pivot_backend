<?php

declare(strict_types=1);

namespace App\Http\Resources\Erp;

use App\Models\ErpSyncError;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property ErpSyncError $resource */
final class ErpSyncErrorResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'employee_no' => $this->resource->employee_no,
            'field' => $this->resource->field,
            'message' => $this->resource->message,
            'row_skipped' => $this->resource->row_skipped,
        ];
    }
}

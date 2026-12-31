<?php

declare(strict_types=1);

namespace App\Http\Resources\OrgChart;

use App\Models\ProjectPackage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProjectPackage */
final class PackageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->public_id, 'name' => $this->name, 'sort_order' => $this->sort_order, 'is_active' => $this->is_active];
    }
}

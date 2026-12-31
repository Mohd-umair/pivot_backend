<?php

declare(strict_types=1);

namespace App\Http\Resources\OrgChart;

use App\Models\ProjectTower;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProjectTower */
final class TowerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id, 'name' => $this->name, 'sort_order' => $this->sort_order, 'is_active' => $this->is_active,
            // The package it is part of; null = none.
            'package' => $this->package?->public_id,
        ];
    }
}

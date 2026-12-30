<?php

declare(strict_types=1);

namespace App\Http\Resources\OrgChart;

use App\Models\OrgChartSection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OrgChartSection */
final class SectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->public_id, 'name' => $this->name, 'sort_order' => $this->sort_order, 'colour' => $this->colour->value, 'row' => $this->chart_row->value];
    }
}

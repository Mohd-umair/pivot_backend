<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

/** The packages, towers and departments of a project. */
final class SetupRequest extends ChartRequest
{
    protected function permission(): string
    {
        return 'org-chart.towers.view';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }
}

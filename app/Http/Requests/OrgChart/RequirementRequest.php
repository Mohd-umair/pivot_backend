<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

/** Open the staff requirement of a project (?project=). */
final class RequirementRequest extends ChartRequest
{
    protected function permission(): string
    {
        return 'org-chart.requirement.view';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }
}

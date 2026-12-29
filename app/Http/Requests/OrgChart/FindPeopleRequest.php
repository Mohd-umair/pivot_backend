<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

/** Look for somebody of another project who works here too. */
final class FindPeopleRequest extends ChartRequest
{
    protected function permission(): string
    {
        return 'org-chart.chart.edit';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['search' => ['required', 'string', 'min:2', 'max:100']];
    }

    public function likePattern(): string
    {
        return '%'.addcslashes(trim((string) $this->validated('search')), '%_\\').'%';
    }
}

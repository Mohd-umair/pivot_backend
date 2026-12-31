<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

/** Open the staff requirement of a project (?project=), of the whole project or of one package (&package=). */
final class RequirementRequest extends ChartRequest
{
    use ReadsRequirementScope;

    protected function permission(): string
    {
        return 'org-chart.requirement.view';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->scopeRules();
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [$this->readScope(...)];
    }
}

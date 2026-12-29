<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Enums\SectionColour;
use App\Models\OrgChartSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

final class SectionRequest extends PartRequest
{
    protected function part(): ?OrgChartSection
    {
        $section = $this->route('section');

        return $section instanceof OrgChartSection ? $section : null;
    }

    /** @return Builder<OrgChartSection> */
    protected function others(): Builder
    {
        return OrgChartSection::query();
    }

    protected function word(): string
    {
        return 'section';
    }

    public function rules(): array
    {
        return [...parent::rules(), 'colour' => ['required', Rule::enum(SectionColour::class)]];
    }
}

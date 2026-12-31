<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Enums\SectionColour;
use App\Enums\SectionRow;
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
        return 'department';
    }

    public function rules(): array
    {
        return [...parent::rules(), 'colour' => ['required', Rule::enum(SectionColour::class)], 'row' => ['sometimes', Rule::enum(SectionRow::class)]];
    }

    /** @return array<string, mixed> */
    public function attributesToSave(): array
    {
        $values = parent::attributesToSave();
        if (array_key_exists('row', $values)) {
            $values['chart_row'] = $values['row'];
            unset($values['row']);
        }

        return $values;
    }
}

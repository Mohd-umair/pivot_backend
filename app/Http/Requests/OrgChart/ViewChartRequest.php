<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

/** The chart of a project, or the small photos of some of its people. */
final class ViewChartRequest extends ChartRequest
{
    public const int MAX_PHOTOS = 40;

    protected function permission(): string
    {
        return 'org-chart.chart.view';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'people' => ['sometimes', 'array', 'max:'.self::MAX_PHOTOS],
            'people.*' => ['string', 'ulid'],
        ];
    }

    /** @return list<string> */
    public function people(): array
    {
        return array_values((array) $this->validated('people', []));
    }
}

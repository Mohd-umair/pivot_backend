<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Enums\WorkShift;
use App\Models\OrgChartSection;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Where a box of the chart stands: under whom, beside whom, its package, tower,
 * section and shift. The lines are checked against the chart by App\Services\OrgChart\ChartPlacement.
 *
 * A box in a tower is in the package of that tower, whatever `package` says. Without
 * a tower, `package` is the package of the box; left out, the package stays as it is.
 */
abstract class PlacementRequest extends ChartRequest
{
    private ?ProjectPackage $package = null;

    private ?ProjectTower $tower = null;

    private ?OrgChartSection $section = null;

    protected function permission(): string
    {
        return 'org-chart.chart.edit';
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // Ids of boxes of this chart.
            'reports_to' => ['present', 'nullable', 'string', 'ulid'], // null = top of the chart
            'leads_with' => ['sometimes', 'nullable', 'string', 'ulid'],
            'coordinates_with' => ['sometimes', 'nullable', 'string', 'ulid'],
            'package' => ['sometimes', 'nullable', 'string', 'ulid'],
            'tower' => ['present', 'nullable', 'string', 'ulid'],
            'section' => ['present', 'nullable', 'string', 'ulid'],
            'shift' => ['required', Rule::enum(WorkShift::class)],
            'with_team' => ['sometimes', 'boolean'],
        ];
    }

    /** Package, tower and section must be of this project. */
    protected function checkPlace(Validator $validator): void
    {
        $project = $this->project();
        if ($this->input('package') !== null) {
            $this->package = ProjectPackage::query()->where('project_id', $project->id)->where('public_id', $this->input('package'))->first();
            if ($this->package === null) {
                $validator->errors()->add('package', 'Choose a package of this project.');
            }
        }
        if ($this->input('tower') !== null) {
            $this->tower = ProjectTower::query()->where('project_id', $project->id)->where('public_id', $this->input('tower'))->first();
            if ($this->tower === null) {
                $validator->errors()->add('tower', 'Choose a tower of this project.');
            }
        }
        if ($this->input('section') !== null) {
            $this->section = OrgChartSection::query()->where('project_id', $project->id)->where('public_id', $this->input('section'))->first();
            if ($this->section === null) {
                $validator->errors()->add('section', 'Choose a section of this project.');
            }
        }
    }

    /** @return array{reports_to: string|null, leads_with?: string|null, coordinates_with?: string|null} */
    public function lines(): array
    {
        $lines = ['reports_to' => $this->id('reports_to')];
        foreach (['leads_with', 'coordinates_with'] as $key) {
            if ($this->has($key)) {
                $lines[$key] = $this->id($key);
            }
        }

        return $lines;
    }

    /** @return array{package_id?: int|null, tower_id: int|null, section_id: int|null, shift: WorkShift} */
    public function place(): array
    {
        $package = match (true) {
            $this->tower !== null => ['package_id' => $this->tower->package_id],
            $this->has('package') => ['package_id' => $this->package?->id],
            default => [],
        };

        return [...$package, 'tower_id' => $this->tower?->id, 'section_id' => $this->section?->id, 'shift' => WorkShift::from((string) $this->validated('shift'))];
    }

    private function id(string $key): ?string
    {
        $id = $this->validated($key);

        return is_string($id) ? $id : null;
    }
}

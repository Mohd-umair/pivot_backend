<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Enums\WorkShift;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\OrgChartSection;
use App\Models\ProjectTower;
use App\Services\OrgChart\ChartPeople;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Put one or more people under a manager (or at the top), or move them. */
final class PlaceRequest extends ChartRequest
{
    /** @var Collection<int, Employee> */
    private Collection $people;

    private ?Employee $manager = null;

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
            'people' => ['required', 'array', 'min:1', 'max:100'],
            'people.*' => ['string', 'ulid', 'distinct'],
            'reports_to' => ['present', 'nullable', 'string', 'ulid'], // null = top of the chart
            'tower' => ['present', 'nullable', 'string', 'ulid'],
            'section' => ['present', 'nullable', 'string', 'ulid'],
            'shift' => ['required', Rule::enum(WorkShift::class)],
            'with_team' => ['sometimes', 'boolean'],
        ];
    }

    /** @return list<callable> */
    public function after(ChartPeople $chart): array
    {
        return [function (Validator $validator) use ($chart): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $project = $this->project();
            $ids = $this->input('people');
            $everybody = fn () => $chart->working($project->company_id);

            // Of this project, on its chart already, or somebody of a project whose people the user may see.
            $this->people = $everybody()->whereIn('public_id', $ids)->get()->toBase();
            $onChart = OrgChartMember::query()->where('project_id', $project->id)->whereIn('employee_id', $this->people->pluck('id'))->pluck('employee_id');
            $mine = Employee::query()->whereIn('id', $this->people->pluck('id'))->pluck('id');
            $allowed = $this->people->filter(static fn (Employee $e): bool => $e->current_project_id === $project->id || $onChart->contains($e->id) || $mine->contains($e->id));
            $fits = $chart->chartable($everybody())->whereIn('id', $allowed->pluck('id'))->pluck('id')->merge($onChart);
            if ($allowed->count() !== count($ids)) {
                $validator->errors()->add('people', 'Somebody you chose is not here any more. Open the chart again.');
            } elseif ($hidden = $allowed->first(static fn (Employee $e): bool => ! $fits->contains($e->id))) {
                $validator->errors()->add('people', "The designation of {$hidden->full_name} is not shown on charts.");
            }

            if ($this->input('reports_to') !== null) {
                $this->manager = $everybody()->where('public_id', $this->input('reports_to'))->first();
                if ($this->manager === null) {
                    $validator->errors()->add('reports_to', 'This manager is not here any more. Choose somebody else.');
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
        }];
    }

    /** @return Collection<int, Employee> */
    public function people(): Collection
    {
        return $this->people;
    }

    public function manager(): ?Employee
    {
        return $this->manager;
    }

    /** @return array{tower_id: int|null, section_id: int|null, shift: WorkShift} */
    public function place(): array
    {
        return ['tower_id' => $this->tower?->id, 'section_id' => $this->section?->id, 'shift' => WorkShift::from((string) $this->validated('shift'))];
    }
}

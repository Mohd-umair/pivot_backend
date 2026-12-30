<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\OrgChart\ChartPeople;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/** Put one or more people under a manager (or at the top), move them, or put one person in a vacant post. */
final class PlaceRequest extends PlacementRequest
{
    /** @var Collection<int, Employee> */
    private Collection $people;

    private ?OrgChartMember $vacant = null;

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'people' => ['required', 'array', 'min:1', 'max:100'],
            'people.*' => ['string', 'ulid', 'distinct'],
            'post' => ['sometimes', 'nullable', 'string', 'ulid'], // the vacant post the one person takes
        ];
    }

    /** @return list<callable> */
    public function after(ChartPeople $chart, ManpowerAccess $access): array
    {
        return [function (Validator $validator) use ($chart, $access): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $project = $this->project();
            $ids = $this->input('people');
            $everybody = fn () => $chart->working($project->company_id);

            // Of this project, on its chart already, or somebody of a project whose people the user may see.
            // With org-chart.candidates.view on this project: anybody of the company.
            /** @var User $user */
            $user = $this->user();
            $anybody = $access->can($user, 'org-chart.candidates.view', $project->id);
            $this->people = $everybody()->whereIn('public_id', $ids)->get()->toBase();
            $onChart = OrgChartMember::query()->where('project_id', $project->id)->whereIn('employee_id', $this->people->pluck('id'))->pluck('employee_id');
            $mine = Employee::query()->whereIn('id', $this->people->pluck('id'))->pluck('id');
            $allowed = $this->people->filter(static fn (Employee $e): bool => $anybody || $e->current_project_id === $project->id || $onChart->contains($e->id) || $mine->contains($e->id));
            $fits = $chart->chartable($everybody())->whereIn('id', $allowed->pluck('id'))->pluck('id')->merge($onChart);
            if ($allowed->count() !== count($ids)) {
                $validator->errors()->add('people', 'Somebody you chose is not here any more. Open the chart again.');
            } elseif ($hidden = $allowed->first(static fn (Employee $e): bool => ! $fits->contains($e->id))) {
                $validator->errors()->add('people', "The designation of {$hidden->full_name} is not shown on charts.");
            }

            if (is_string($this->input('post'))) {
                $this->vacant = OrgChartMember::query()->where('project_id', $project->id)->where('public_id', $this->input('post'))->first();
                if ($this->vacant?->isVacant() !== true) {
                    $validator->errors()->add('post', 'This vacant post is not here any more. Open the chart again.');
                } elseif (count($ids) !== 1) {
                    $validator->errors()->add('people', 'Choose one person for a vacant post.');
                }
            }
            $this->checkPlace($validator);
        }];
    }

    /** @return Collection<int, Employee> */
    public function people(): Collection
    {
        return $this->people;
    }

    public function vacantPost(): ?OrgChartMember
    {
        return $this->vacant;
    }
}

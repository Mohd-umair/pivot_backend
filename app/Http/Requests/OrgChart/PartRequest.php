<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\OrgChartSection;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** Add a package, a tower or a department to a project (POST), or change it (PUT). */
abstract class PartRequest extends FormRequest
{
    private ?Project $project = null;

    /** The record in the address, null when adding. */
    abstract protected function part(): ProjectPackage|ProjectTower|OrgChartSection|null;

    /** @return Builder<ProjectPackage>|Builder<ProjectTower>|Builder<OrgChartSection> */
    abstract protected function others(): Builder;

    /** What it is called in a message: "package", "tower" or "department". */
    abstract protected function word(): string;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $part = $this->part();
        $this->project = $part === null
            ? $access->project($user, $this->string('project')->toString(), 'org-chart.towers.add')
            : $part->project;

        return $this->project !== null && ($part === null || $access->can($user, 'org-chart.towers.edit', $part->project_id));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($name = $this->input('name'))) {
            $this->merge(['name' => Str::squish($name)]);
        }
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', $this->nameIsFree(...)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999'],
        ];
    }

    /** The project it belongs to; known once the request is authorised. */
    protected function project(): Project
    {
        /** @var Project */
        return $this->project;
    }

    /** @return array<string, mixed> */
    public function attributesToSave(): array
    {
        $project = $this->project();

        return [
            'project_id' => $project->id,
            // A new one goes to the end.
            'sort_order' => $this->part()->sort_order ?? min(999, 1 + (int) $this->others()->where('project_id', $project->id)->max('sort_order')),
            ...$this->validated(),
        ];
    }

    private function nameIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = $this->project !== null && is_string($value) && $this->others()
            ->where('project_id', $this->project->id)->whereRaw('lower(name) = ?', [mb_strtolower($value)])
            ->when($this->part(), static fn (Builder $q, $part) => $q->whereKeyNot($part->id))->exists();
        if ($taken) {
            $fail("This project already has a {$this->word()} with this name.");
        }
    }
}

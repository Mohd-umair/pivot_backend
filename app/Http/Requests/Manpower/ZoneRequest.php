<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use App\Models\ProjectZone;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Add a work area (zone) to a project (POST), or change it (PUT). `package` and `tower`
 * say what it is part of (null = none; left out = as it is). An area in a tower is in
 * the package of that tower.
 */
final class ZoneRequest extends FormRequest
{
    private ?Project $project = null;

    private ?ProjectPackage $package = null;

    private ?ProjectTower $tower = null;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $zone = $this->zone();
        if ($zone !== null) {
            $this->project = $zone->project;

            return $access->can($user, 'manpower.zones.edit', $zone->project_id);
        }
        $this->project = $access->project($user, $this->string('project')->toString(), 'manpower.zones.add');

        return true; // an unknown project is a validation error
    }

    protected function prepareForValidation(): void
    {
        if (is_string($name = $this->input('name'))) {
            $this->merge(['name' => Str::squish($name)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => [$this->zone() === null ? 'required' : 'exclude', 'string', $this->projectIsMine(...)],
            'name' => ['required', 'string', 'max:100', $this->nameIsFree(...)],
            'package' => ['sometimes', 'nullable', 'string', 'ulid', $this->packageIsHere(...)],
            'tower' => ['sometimes', 'nullable', 'string', 'ulid', $this->towerIsHere(...)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{project_id: int, package_id: int|null, tower_id: int|null, name: string, is_active: bool} */
    public function attributesToSave(): array
    {
        /** @var Project $project */
        $project = $this->project;
        $zone = $this->zone();
        $tower = $this->has('tower') || $zone?->tower_id === null ? $this->tower : ProjectTower::query()->find($zone->tower_id);
        $package = $this->has('package') ? $this->package?->id : $zone?->package_id;

        return [
            'project_id' => $project->id,
            // The package of the tower, whatever else was sent.
            'package_id' => $tower === null ? $package : $tower->package_id,
            'tower_id' => $tower?->id,
            'name' => (string) $this->validated('name'),
            'is_active' => (bool) ($this->validated('is_active') ?? $zone->is_active ?? true),
        ];
    }

    private function packageIsHere(string $attribute, mixed $value, Closure $fail): void
    {
        $this->package = $this->project === null || ! is_string($value) ? null
            : ProjectPackage::query()->where('project_id', $this->project->id)->where('public_id', $value)->first();
        if ($this->package === null) {
            $fail('Choose a package of this project.');
        }
    }

    private function towerIsHere(string $attribute, mixed $value, Closure $fail): void
    {
        $this->tower = $this->project === null || ! is_string($value) ? null
            : ProjectTower::query()->where('project_id', $this->project->id)->where('public_id', $value)->first();
        if ($this->tower === null) {
            $fail('Choose a tower of this project.');
        }
    }

    private function projectIsMine(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->project === null) {
            $fail('Choose a project you may set up.');
        }
    }

    private function nameIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = $this->project !== null && is_string($value) && ProjectZone::query()
            ->where('project_id', $this->project->id)->whereRaw('lower(name) = ?', [mb_strtolower($value)])
            ->when($this->zone(), static fn ($q, ProjectZone $z) => $q->whereKeyNot($z->id))->exists();
        if ($taken) {
            $fail('This project already has a work area with this name.');
        }
    }

    private function zone(): ?ProjectZone
    {
        $zone = $this->route('zone');

        return $zone instanceof ProjectZone ? $zone : null;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Validator;

/** Add a tower to a project, or change it. `package` says which package it is part of (null = none). */
final class TowerRequest extends PartRequest
{
    private ?ProjectPackage $package = null;

    protected function part(): ?ProjectTower
    {
        $tower = $this->route('tower');

        return $tower instanceof ProjectTower ? $tower : null;
    }

    /** @return Builder<ProjectTower> */
    protected function others(): Builder
    {
        return ProjectTower::query();
    }

    protected function word(): string
    {
        return 'tower';
    }

    public function rules(): array
    {
        return [...parent::rules(), 'is_active' => ['sometimes', 'boolean'], 'package' => ['sometimes', 'nullable', 'string', 'ulid']];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! is_string($id = $this->input('package'))) {
                return;
            }
            $this->package = ProjectPackage::query()->where('project_id', $this->project()->id)->where('public_id', $id)->first();
            if ($this->package === null) {
                $validator->errors()->add('package', 'Choose a package of this project.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function attributesToSave(): array
    {
        $values = parent::attributesToSave();
        unset($values['package']);

        return $values;
    }

    /** Whether the request says which package the tower is part of; left out, it stays where it is. */
    public function saysPackage(): bool
    {
        return $this->has('package');
    }

    public function package(): ?ProjectPackage
    {
        return $this->package;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Validator;

/** Add a package to a project, or change it. `towers` says which towers are part of it. */
final class PackageRequest extends PartRequest
{
    /** @var Collection<int, ProjectTower>|null */
    private ?Collection $towers = null;

    protected function part(): ?ProjectPackage
    {
        $package = $this->route('package');

        return $package instanceof ProjectPackage ? $package : null;
    }

    /** @return Builder<ProjectPackage> */
    protected function others(): Builder
    {
        return ProjectPackage::query();
    }

    protected function word(): string
    {
        return 'package';
    }

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'is_active' => ['sometimes', 'boolean'],
            'towers' => ['sometimes', 'array', 'max:200'],
            'towers.*' => ['string', 'ulid', 'distinct'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! is_array($ids = $this->input('towers'))) {
                return;
            }
            $this->towers = ProjectTower::query()->where('project_id', $this->project()->id)->whereIn('public_id', $ids)->get();
            if ($this->towers->count() !== count($ids)) {
                $validator->errors()->add('towers', 'Choose towers of this project.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function attributesToSave(): array
    {
        $values = parent::attributesToSave();
        unset($values['towers']);

        return $values;
    }

    /**
     * The towers that are part of the package from now on; null = not said, they stay as they are.
     *
     * @return Collection<int, ProjectTower>|null
     */
    public function towers(): ?Collection
    {
        return $this->towers;
    }
}

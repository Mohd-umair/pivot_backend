<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\ProjectTower;
use Illuminate\Database\Eloquent\Builder;

final class TowerRequest extends PartRequest
{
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
        return [...parent::rules(), 'is_active' => ['sometimes', 'boolean']];
    }
}

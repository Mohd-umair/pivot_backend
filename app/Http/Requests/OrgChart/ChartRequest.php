<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\Project;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Foundation\Http\FormRequest;

/** A request about the chart of one project (?project=). Each child names the permission it needs there. */
abstract class ChartRequest extends FormRequest
{
    private ?Project $project = null;

    abstract protected function permission(): string;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $this->project = $access->project($user, $this->string('project')->toString(), $this->permission());

        return $this->project !== null;
    }

    public function project(): Project
    {
        /** @var Project */
        return $this->project;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\OrgChart;

use App\Models\Project;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Foundation\Http\FormRequest;

/** The standard structure as a chart: counted on one project (?project=), or on every project whose chart the user may see. */
final class StructureRequest extends FormRequest
{
    private const string PERMISSION = 'org-chart.chart.view';

    private ?Project $project = null;

    public function authorize(ManpowerAccess $access): bool
    {
        if (! $this->filled('project')) {
            return true; // the route already asks for the permission on some project
        }
        /** @var User $user */
        $user = $this->user();
        $this->project = $access->project($user, $this->string('project')->toString(), self::PERMISSION);

        return $this->project !== null;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['project' => ['sometimes', 'nullable', 'string']];
    }

    /**
     * The projects to count on; null = every project of the company.
     *
     * @return list<int>|null
     */
    public function projectIds(ManpowerAccess $access): ?array
    {
        /** @var User $user */
        $user = $this->user();

        return $this->project !== null ? [$this->project->id] : $access->projectIds($user, self::PERMISSION);
    }
}

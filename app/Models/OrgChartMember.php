<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkShift;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use App\Models\Scopes\ProjectScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Where one employee stands on the organisation chart of a project.
 * The row stays when the person leaves the project; App\Services\OrgChart\OrgChart
 * decides who is shown.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property int $employee_id
 * @property int|null $reports_to_id another row of the same chart; null = top of the chart
 * @property int|null $tower_id null = the whole project
 * @property int|null $section_id
 * @property WorkShift $shift
 * @property bool $is_shared the person belongs to another project, but works here too
 * @property-read Employee|null $employee
 * @property-read OrgChartMember|null $manager
 * @property-read ProjectTower|null $tower
 * @property-read OrgChartSection|null $section
 */
#[Fillable(['project_id', 'employee_id', 'reports_to_id', 'tower_id', 'section_id', 'shift', 'is_shared'])]
class OrgChartMember extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['shift' => 'day', 'is_shared' => false];

    protected function casts(): array
    {
        return ['shift' => WorkShift::class, 'is_shared' => 'boolean'];
    }

    /**
     * The chart's project decides who may see the person here, not the list of employees.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope(ProjectScope::class);
    }

    /** @return BelongsTo<OrgChartMember, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reports_to_id')->withTrashed();
    }

    /** @return BelongsTo<ProjectTower, $this> */
    public function tower(): BelongsTo
    {
        return $this->belongsTo(ProjectTower::class);
    }

    /** @return BelongsTo<OrgChartSection, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(OrgChartSection::class);
    }
}

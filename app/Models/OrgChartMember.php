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
 * One box of the organisation chart of a project: where an employee stands,
 * or a vacant post (no employee, only a title). The row stays when the person
 * leaves the project; App\Services\OrgChart\OrgChart decides who is shown.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property int|null $employee_id null = a vacant post
 * @property string|null $post_title what a vacant post is called
 * @property int|null $reports_to_id another row of the same chart; null = top of the chart
 * @property int|null $leads_with_id the row this one leads a team together with: both work under the same person
 * @property int|null $coordinates_with_id a second person, shown with a dashed line
 * @property int|null $tower_id null = the whole project
 * @property int|null $section_id
 * @property WorkShift $shift
 * @property bool $is_shared the person belongs to another project, but works here too
 * @property-read Employee|null $employee
 * @property-read OrgChartMember|null $manager
 * @property-read ProjectTower|null $tower
 * @property-read OrgChartSection|null $section
 */
#[Fillable(['project_id', 'employee_id', 'post_title', 'reports_to_id', 'leads_with_id', 'coordinates_with_id', 'tower_id', 'section_id', 'shift', 'is_shared'])]
class OrgChartMember extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['shift' => 'day', 'is_shared' => false];

    protected function casts(): array
    {
        return ['shift' => WorkShift::class, 'is_shared' => 'boolean'];
    }

    public function isVacant(): bool
    {
        return $this->employee_id === null;
    }

    /** For a message: the name of the person, or what the vacant post is called. */
    public function label(): string
    {
        return $this->employee->full_name ?? "the vacant post {$this->post_title}";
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

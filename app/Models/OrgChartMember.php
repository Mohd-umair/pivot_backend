<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmployeeStatus;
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
 * One box of the organisation chart of a project: a post. It has a designation
 * from the list of positions (or an own name), and a person in it or nobody yet.
 * The post stays when its person leaves the project or the company: it stands
 * vacant then, with everybody under it still in place.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property int|null $employee_id who is in the post; null = nobody yet. Somebody who left stays here until another person gets the post
 * @property int|null $position_id the designation of the post
 * @property string|null $post_title an own name for the post, shown instead of the designation
 * @property int|null $reports_to_id another row of the same chart; null = top of the chart
 * @property int|null $leads_with_id the row this one leads a team together with: both work under the same person
 * @property int|null $coordinates_with_id a second person, shown with a dashed line
 * @property int|null $package_id the package of its tower; a post without a tower can have one of its own
 * @property int|null $tower_id null = the whole project
 * @property int|null $section_id
 * @property WorkShift $shift
 * @property bool $is_shared the person belongs to another project, but works here too
 * @property-read Employee|null $employee
 * @property-read Position|null $position
 * @property-read OrgChartMember|null $manager
 * @property-read ProjectPackage|null $package
 * @property-read ProjectTower|null $tower
 * @property-read OrgChartSection|null $section
 */
#[Fillable(['project_id', 'employee_id', 'position_id', 'post_title', 'reports_to_id', 'leads_with_id', 'coordinates_with_id', 'package_id', 'tower_id', 'section_id', 'shift', 'is_shared'])]
class OrgChartMember extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['shift' => 'day', 'is_shared' => false];

    protected function casts(): array
    {
        return ['shift' => WorkShift::class, 'is_shared' => 'boolean'];
    }

    /** Nobody is in the post: it was never filled or was emptied, or its person left the project or the company. */
    public function isVacant(): bool
    {
        $person = $this->employee;

        return $person === null || $person->status === EmployeeStatus::Left
            || (! $this->is_shared && $person->current_project_id !== $this->project_id);
    }

    /** The person in the post now. */
    public function holder(): ?Employee
    {
        return $this->isVacant() ? null : $this->employee;
    }

    /** The person who was in the post until they left; the post is theirs again if they come back before somebody else gets it. */
    public function former(): ?Employee
    {
        return $this->isVacant() ? $this->employee : null;
    }

    /** What the post is called. */
    public function title(): string
    {
        return $this->post_title ?? $this->position->title ?? $this->employee?->position->title ?? 'Post';
    }

    /** For a message: the name of the person, or what the vacant post is called. */
    public function label(): string
    {
        return $this->holder()->full_name ?? "the vacant post {$this->title()}";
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

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class)->withTrashed();
    }

    /** @return BelongsTo<OrgChartMember, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reports_to_id')->withTrashed();
    }

    /** @return BelongsTo<ProjectPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(ProjectPackage::class, 'package_id');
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

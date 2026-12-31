<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A work area: a place of a project where a foreman's team works. It can be
 * part of a package and of a tower; both empty = an area of the whole project.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property int|null $package_id
 * @property int|null $tower_id
 * @property string $name
 * @property bool $is_active
 * @property-read Project $project
 * @property-read ProjectPackage|null $package
 * @property-read ProjectTower|null $tower
 */
#[Fillable(['project_id', 'package_id', 'tower_id', 'name', 'is_active'])]
class ProjectZone extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<ProjectPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(ProjectPackage::class, 'package_id');
    }

    /** @return BelongsTo<ProjectTower, $this> */
    public function tower(): BelongsTo
    {
        return $this->belongsTo(ProjectTower::class, 'tower_id');
    }
}

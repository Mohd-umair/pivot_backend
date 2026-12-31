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
 * A tower (building) of a project. A project of villas has none.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property int|null $package_id the package this tower is part of; null = none
 * @property string $name
 * @property int $sort_order
 * @property bool $is_active
 * @property-read Project $project
 * @property-read ProjectPackage|null $package
 */
#[Fillable(['project_id', 'package_id', 'name', 'sort_order', 'is_active'])]
class ProjectTower extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['sort_order' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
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
}

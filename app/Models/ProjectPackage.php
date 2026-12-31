<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A package of a project: a part of it that one team builds. It holds one
 * tower or several buildings. A project needs no packages.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property string $name
 * @property int $sort_order
 * @property bool $is_active
 * @property-read Project $project
 * @property-read Collection<int, ProjectTower> $towers
 */
#[Fillable(['project_id', 'name', 'sort_order', 'is_active'])]
class ProjectPackage extends Model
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

    /** @return HasMany<ProjectTower, $this> */
    public function towers(): HasMany
    {
        return $this->hasMany(ProjectTower::class, 'package_id')->orderBy('sort_order')->orderBy('id');
    }
}

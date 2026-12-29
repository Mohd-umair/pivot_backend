<?php

declare(strict_types=1);

namespace App\Models;

use App\Contracts\Auth\OwnedByProject;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An incident on a project; it can involve several workers, each with their own injury.
 *
 * @property int $id
 * @property int $project_id
 * @property string $report_no
 * @property Carbon $occurred_at
 * @property int $incident_type_id
 * @property string|null $description
 * @property-read IncidentType $incidentType
 * @property-read Project $project
 * @property-read Collection<int, IncidentEmployee> $involvements
 */
#[Fillable(['project_id', 'report_no', 'occurred_at', 'incident_type_id', 'description'])]
class Incident extends Model implements OwnedByProject
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    public function permissionProjectId(): int
    {
        return $this->project_id;
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<IncidentType, $this> */
    public function incidentType(): BelongsTo
    {
        return $this->belongsTo(IncidentType::class)->withTrashed();
    }

    /** @return HasMany<IncidentEmployee, $this> */
    public function involvements(): HasMany
    {
        return $this->hasMany(IncidentEmployee::class);
    }

    /** @return BelongsToMany<Employee, $this> */
    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'incident_employees')
            ->wherePivotNull('deleted_at')
            ->withPivot(['injury_type_id', 'lost_days'])
            ->withTimestamps();
    }

    protected function auditLogName(): string
    {
        return 'hse';
    }
}

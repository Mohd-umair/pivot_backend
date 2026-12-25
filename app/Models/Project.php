<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A construction project (the 39 values in "Location Name"); Head Office is also a row.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property ProjectStatus $status
 * @property bool $is_head_office
 * @property string|null $kind 'department' or 'project' chosen by an admin; null = App\Support\ProjectGroup decides
 * @property string|null $client
 * @property string|null $location_city
 * @property Carbon|null $start_date
 * @property Carbon|null $end_date
 */
#[Fillable(['company_id', 'code', 'name', 'client', 'location_city', 'status', 'is_head_office', 'kind', 'start_date', 'end_date'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use AuditsChanges, HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'active',
        'is_head_office' => false,
        'kind' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'is_head_office' => 'boolean',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'current_project_id');
    }

    /**
     * Limit to the given project ids; null means "all projects".
     *
     * @param  Builder<Project>  $query
     * @param  list<int>|null  $projectIds
     */
    public function scopeAccessible(Builder $query, ?array $projectIds): void
    {
        if ($projectIds !== null) {
            $query->whereIn($this->qualifyColumn('id'), $projectIds);
        }
    }
}
